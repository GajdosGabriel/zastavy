import { defineStore } from "pinia";
import { computed, ref, watch } from "vue";
import axiosInstance from "../axiosInstance";
import useErrors from "./StoreErrors";
import useCustomer from "./StoreCustomers";
import useCheckoutOptions from "./StoreCheckoutOptions";
import useUsers from "./StoreUsers";
import { prepareOrderSubmission, finishOrderSubmission } from "../models/orderSubmission";

const CART_STORAGE_KEY = "form";
// Fakturačné údaje verejného košíka. Admin formulár (Nová objednávka) ich nesmie
// zapisovať — preto vlastný kľúč a zápis len pre zákazníka, nie pre obsluhu.
export const CUSTOMER_STORAGE_KEY = "cart-customer";
const DELIVERY_STORAGE_KEY = "delivery";

const STAFF_ROLES = ['super-admin', 'admin', 'manager', 'sales', 'warehouse'];

/** Prázdna doručovacia adresa — tvar, aký očakáva API aj DeliveryAddressFields. */
export const emptyDeliveryAddress = () => ({
    company: "",
    name: "",
    street: "",
    postcode: "",
    city: "",
    phone: "",
    note: "",
    label: "",
    save_address: false,
});

// Limity musia sedieť s config/media.php na API.
export const ATTACHMENT_MAX_FILES = 5;
export const ATTACHMENT_MAX_SIZE = 10 * 1024 * 1024;
export const ATTACHMENT_EXTENSIONS = [
    "pdf", "jpg", "jpeg", "png", "gif", "webp", "svg",
    "ai", "eps", "cdr", "psd", "zip", "rar", "doc", "docx", "xls", "xlsx",
];

/**
 * Objednávka s prílohami sa posiela ako multipart/form-data, takže vnorené
 * polia (customer, orderProducts) treba rozpísať do `kľúč[podkľúč]` zápisu,
 * ktorý PHP poskladá späť. Booleany idú ako 1/0 — validačné pravidlo `boolean`
 * reťazce "true"/"false" neuznáva.
 */
const appendFormData = (form: FormData, value: any, key = ""): void => {
    if (value === null || value === undefined) return;

    if (value instanceof File || value instanceof Blob) {
        form.append(key, value);
    } else if (Array.isArray(value)) {
        value.forEach((item, index) => appendFormData(form, item, `${key}[${index}]`));
    } else if (typeof value === "object") {
        Object.entries(value).forEach(([childKey, childValue]) =>
            appendFormData(form, childValue, key ? `${key}[${childKey}]` : childKey)
        );
    } else if (typeof value === "boolean") {
        form.append(key, value ? "1" : "0");
    } else {
        form.append(key, String(value));
    }
};

const toPositiveNumber = (value: any, fallback = 0): number => {
    const number = Number(value);
    return Number.isFinite(number) && number > 0 ? number : fallback;
};

const toPositiveInt = (value: any, fallback = 1): number => {
    const number = Math.round(Number(value));
    return Number.isFinite(number) && number >= 1 ? number : fallback;
};

/**
 * Kľúč položky košíka je variant, nie produkt — dva rozmery tej istej vlajky
 * sú dve samostatné položky. Staršie košíky v localStorage variant nemajú,
 * tie sa kľúčujú produktom a server im doplní predvolený variant.
 */
const cartKey = (item: any): string =>
    item?.is_custom ? String(item.key ?? item.id) : item?.variant_id ? `v${item.variant_id}` : `p${item?.product_id ?? item?.id}`;

const normalizeCartItem = (item: any) => {
    const minOrder = toPositiveNumber(item?.min_order, 1);
    const inputOrder = Math.max(
        toPositiveNumber(item?.input_order, minOrder),
        minOrder
    );

    return {
        ...item,
        product_id: item?.product_id ?? item?.id ?? null,
        variant_id: item?.variant_id ?? null,
        variant_name: item?.variant_name ?? null,
        active_price: toPositiveNumber(item?.active_price),
        input_order: inputOrder,
        min_order: minOrder,
        key: cartKey(item),
    };
};

/**
 * Položka košíka z produktu a zvoleného variantu.
 */
export const cartItemFrom = (product: any, variant: any, quantity: number) => {
    const minOrder = toPositiveNumber(variant?.min_order, 1);

    return normalizeCartItem({
        product_id: product?.id,
        variant_id: variant?.id ?? null,
        name: product?.name,
        variant_name: variant?.name ?? null,
        slug: product?.slug,
        description: product?.description,
        thumb: variant?.thumb || product?.thumb,
        unit_value: product?.unit_value,
        vat: product?.vat,
        active_price: variant?.active_price ?? variant?.price,
        min_order: minOrder,
        input_order: Math.max(toPositiveNumber(quantity, minOrder), minOrder),
    });
};

const readJsonStorage = (key: string, fallback: any) => {
    try {
        const value = localStorage.getItem(key);
        return value ? JSON.parse(value) : fallback;
    } catch {
        localStorage.removeItem(key);
        return fallback;
    }
};

// Setup-store (defineStore s funkciou): povoľuje interné `watch` pre side-effecty
// (perzistencia košíka/zákazníka do localStorage) – v options-store by to nešlo.
export const useCheckouts = defineStore("checkouts", () => {
    const carts = ref<any[]>([]);
    let submitting = false;
    const note = ref("");
    const customerOrderNumber = ref("");
    // Košík naplnený z objednávky z e-mailu — server pôvodný mail pripojí k objednávke.
    const emailOrderDraftId = ref<number | null>(null);
    const priceAdjustment = ref<any>(null);
    // Prílohy zámerne neputujú do localStorage — File objekty sa serializovať nedajú.
    const attachments = ref<File[]>([]);
    // Rozpísané fakturačné údaje obsluhy. Do localStorage sa jej údaje nezapisujú,
    // takže bez tohto by ich odchod z košíka („Pokračovať v nákupe") zahodil.
    const customerDraft = ref<{ customer: Record<string, any>; isPrivatePerson: boolean; fromEmail?: boolean } | null>(null);

    // Doručovacia adresa. Kým je `deliverToOtherAddress` vypnuté, tovar ide na
    // fakturačnú adresu a do requestu sa `delivery` vôbec nepridáva.
    const delivery = ref<Record<string, any>>(emptyDeliveryAddress());
    const deliverToOtherAddress = ref(false);
    const deliveryAddressId = ref<number | null>(null);

    const getCarts = computed(() => carts.value);

    // Nahrádza pôvodný `grandCalculate` + module-level `watch` – počíta sa reaktívne.
    const getCheckout = computed(() => ({
        grandTotal: carts.value.reduce(
            (sum, item) =>
                sum +
                toPositiveNumber(item.active_price) *
                    toPositiveNumber(item.input_order),
            0
        ),
        grandQuantity: carts.value.reduce(
            (sum, item) => sum + toPositiveNumber(item.input_order),
            0
        ),
    }));

    const isCurrentUserStaff = (): boolean =>
        Boolean(useUsers().getUser?.roles?.some((role: string) => STAFF_ROLES.includes(role)));

    const setlocalStorage = (): void => {
        const items = isCurrentUserStaff()
            ? carts.value.filter((item) => !item.is_custom)
            : carts.value;
        localStorage.setItem(CART_STORAGE_KEY, JSON.stringify(items));
    };

    const setlocalStorageCustomer = (): void => {
        if (isCurrentUserStaff()) {
            return;
        }
        localStorage.setItem(
            CUSTOMER_STORAGE_KEY,
            JSON.stringify(useCustomer().getCustomer)
        );
    };

    const submitCartToIndex = (data: any): void => {
        const cartItem = normalizeCartItem(data);
        const existingItem = carts.value.find((item) => item.key === cartItem.key);

        if (existingItem) {
            existingItem.input_order =
                toPositiveNumber(existingItem.input_order) + cartItem.input_order;
        } else {
            carts.value.push(cartItem);
        }
    };

    const addVariantToCart = (product: any, variant: any, quantity: number): void => {
        submitCartToIndex(cartItemFrom(product, variant, quantity));
    };

    const updateCartQuantity = (cart: any, value: any): void => {
        const existingItem = carts.value.find((item) => item.key === cart.key);

        if (!existingItem) {
            return;
        }

        const minOrder = toPositiveInt(existingItem.min_order, 1);
        existingItem.input_order = Math.max(toPositiveInt(value, minOrder), minOrder);
    };

    const getlocalStorage = (): void => {
        priceAdjustment.value = readJsonStorage("cart-price-adjustment", null);
        const stored = readJsonStorage(CART_STORAGE_KEY, []);
        carts.value = Array.isArray(stored) ? stored.map(normalizeCartItem) : [];

        // Rozpísaná doručovacia adresa prežije obnovenie stránky rovnako ako košík —
        // vypisovať ju druhýkrát je to posledné, čo chce zákazník robiť.
        const storedDelivery = readJsonStorage(DELIVERY_STORAGE_KEY, null);
        if (storedDelivery && typeof storedDelivery === "object") {
            delivery.value = { ...emptyDeliveryAddress(), ...(storedDelivery.address ?? {}) };
            deliverToOtherAddress.value = Boolean(storedDelivery.enabled);
            deliveryAddressId.value = storedDelivery.addressId ?? null;
        }
    };

    const setlocalStorageDelivery = (): void => {
        if (isCurrentUserStaff()) {
            return;
        }
        localStorage.setItem(DELIVERY_STORAGE_KEY, JSON.stringify({
            enabled: deliverToOtherAddress.value,
            address: delivery.value,
            addressId: deliveryAddressId.value,
        }));
    };

    /** Výber z adresára prepíše polia — a zapamätá si, odkiaľ adresa prišla. */
    const applySavedAddress = (address: any | null): void => {
        deliveryAddressId.value = address?.id ?? null;

        if (!address) return;

        delivery.value = {
            ...emptyDeliveryAddress(),
            company: address.company ?? "",
            name: address.name ?? "",
            street: address.street ?? "",
            postcode: address.postcode ?? "",
            city: address.city ?? "",
            phone: address.phone ?? "",
            note: address.note ?? "",
        };
    };

    const resetDelivery = (): void => {
        delivery.value = emptyDeliveryAddress();
        deliverToOtherAddress.value = false;
        deliveryAddressId.value = null;
        localStorage.removeItem(DELIVERY_STORAGE_KEY);
    };

    const removeCart = (cart: any): void => {
        carts.value = carts.value.filter((item) => item.key !== cart.key);
    };

    const resetCarts = (): void => {
        priceAdjustment.value = null;
        emailOrderDraftId.value = null;
        carts.value = [];
        attachments.value = [];
    };

    /**
     * Pridá súbory do košíka a vráti hlášky o tých, ktoré neprešli.
     * Rovnaké limity vynucuje aj server — tu ide o okamžitú spätnú väzbu.
     */
    const addAttachments = (files: File[] | FileList): string[] => {
        const errors: string[] = [];

        Array.from(files ?? []).forEach((file) => {
            const extension = (file.name.split(".").pop() ?? "").toLowerCase();

            if (attachments.value.length >= ATTACHMENT_MAX_FILES) {
                errors.push(`Priložiť môžete najviac ${ATTACHMENT_MAX_FILES} súborov.`);
                return;
            }
            if (!ATTACHMENT_EXTENSIONS.includes(extension)) {
                errors.push(`${file.name}: nepodporovaný typ súboru.`);
                return;
            }
            if (file.size > ATTACHMENT_MAX_SIZE) {
                errors.push(`${file.name}: súbor je väčší ako ${ATTACHMENT_MAX_SIZE / 1024 / 1024} MB.`);
                return;
            }
            if (attachments.value.some((item) => item.name === file.name && item.size === file.size)) {
                return;
            }

            attachments.value.push(file);
        });

        return [...new Set(errors)];
    };

    const removeAttachment = (index: number): void => {
        attachments.value.splice(index, 1);
    };

    // notifyCustomer sa posiela iba pri objednávke zadanej internou obsluhou —
    // verejný e-shop potvrdenie zákazníkovi vždy odosiela (server to aj vynucuje).
    const storeCheckout = async (
        { notifyCustomer = true }: { notifyCustomer?: boolean } = {}
    ): Promise<string | boolean> => {
        if (submitting) return false;
        submitting = true;
        const scope = 'checkout:' + (useUsers().getUser?.id ?? 'guest');
        try {
        const options = useCheckoutOptions();
        let payload: Record<string, any> = {
            customer: useCustomer().getCustomer,
            notify_customer: notifyCustomer,
            // Server si cenu aj tak berie z databázy — posielame len identitu a počet.
            orderProducts: carts.value.map((item) => ({
                id: item.is_custom ? null : item.product_id,
                ...(item.is_custom ? { is_custom: true, name: item.name, unit_value: item.unit_value, vat: item.vat, active_price: item.active_price } : {}),
                variant_id: item.variant_id,
                input_order: item.input_order,
            })),
            note: note.value || null,
            customer_order_number: customerOrderNumber.value.trim() || null,
            shipping_method_id: options.selectedShippingId,
            payment_method_id: options.selectedPaymentId,
            coupon_code: options.getCouponData?.code || null,
            wants_coupon: options.getWantsCoupon,
        };

        const staff = useUsers().getUser?.roles?.some((role: string) =>
            ['super-admin', 'admin', 'manager', 'sales', 'warehouse'].includes(role));
        if (staff) payload.price_adjustment = priceAdjustment.value;
        if (staff && emailOrderDraftId.value) payload.email_order_draft_id = emailOrderDraftId.value;
        if (!staff) {
            payload.customer = { ...payload.customer };
            delete payload.customer.id;
        }

        // Kľúč `delivery` posielame len vtedy, keď zákazník naozaj chce inú
        // adresu — server prázdny objekt síce zahodí, ale netreba ho pýtať.
        if (deliverToOtherAddress.value) {
            payload.delivery = delivery.value;

            if (staff && deliveryAddressId.value) {
                payload.customer_address_id = deliveryAddressId.value;
            }
        }

        payload = await prepareOrderSubmission(payload, attachments.value, scope);

        // S prílohami sa musí ísť cez multipart; bez nich ostáva JSON.
        let body: any = payload;
        if (attachments.value.length) {
            const form = new FormData();
            appendFormData(form, payload);
            attachments.value.forEach((file) => form.append("attachments[]", file));
            body = form;
        }

        try {
            const response = await axiosInstance.post("/checkouts", body);
            finishOrderSubmission(scope);
            localStorage.removeItem(CUSTOMER_STORAGE_KEY);
            carts.value = [];
            priceAdjustment.value = null;
            attachments.value = [];
            note.value = "";
            customerOrderNumber.value = "";
            emailOrderDraftId.value = null;
            resetDelivery();
            useCustomer().resetCustomer();
            customerDraft.value = null;
            options.reset();
            return response.data?.uuid ?? true;
        } catch (e) {
            useErrors().setErrors(e);
            return false;
        }
        } catch (e) {
            useErrors().setErrors(e);
            return false;
        } finally {
            submitting = false;
        }
    };

    // Side-effecty pôvodne v module-level `watch(state, ...)` – teraz vnútri setup-store.
    watch(priceAdjustment, value => {
        if (isCurrentUserStaff()) return;
        localStorage.setItem("cart-price-adjustment", JSON.stringify(value));
    }, { deep: true });
    watch(carts, () => setlocalStorage(), { deep: true });
    watch(
        () => useCustomer().getCustomer,
        () => setlocalStorageCustomer(),
        { deep: true }
    );
    watch([delivery, deliverToOtherAddress, deliveryAddressId], () => setlocalStorageDelivery(), { deep: true });

    return {
        carts,
        priceAdjustment,
        note,
        customerOrderNumber,
        emailOrderDraftId,
        attachments,
        customerDraft,
        delivery,
        deliverToOtherAddress,
        deliveryAddressId,
        applySavedAddress,
        resetDelivery,
        addAttachments,
        removeAttachment,
        getCarts,
        getCheckout,
        submitCartToIndex,
        addVariantToCart,
        updateCartQuantity,
        setlocalStorage,
        setlocalStorageCustomer,
        getlocalStorage,
        removeCart,
        resetCarts,
        storeCheckout,
    };
});

export default useCheckouts;
