<script setup>
import { computed, onUnmounted, ref, watch } from "vue";
import BaseLayout from "../layout/BaseLayout.vue";
import { useProducts } from "../../store/StoreProducts";
import { useImages } from "../../store/StoreImages";
import useCheckouts from "../../store/StoreCheckouts";
import { useRoute } from "vue-router";
import { storeToRefs } from "pinia";
import kosik from "../checkout/kosikLink.vue";
import kosikButton from "../icons/kosik.vue";
import { discountPercent, formatDecimal, formatPrice, formatPriceWithoutVat, formatUnitName } from "../../models/functions";
import DiscountBadge from "./components/DiscountBadge.vue";
import RequiredMark from "../forms/RequiredMark.vue";
import VariantPicker from "./components/VariantPicker.vue";
import { applySeo, setJsonLd, productJsonLd, breadcrumbJsonLd, organizationJsonLd } from "../../models/seo";
import { sanitizeHtml, htmlToText } from "../../models/html";
import { useCheckoutOptions } from "../../store/StoreCheckoutOptions";

// store.product je reaktívny aj mutovateľný (Pinia proxy); getProduct getter cez storeToRefs.
const productStore = useProducts();
const { getProduct } = storeToRefs(productStore);
const { fetchProduct, resetProduct } = productStore;
const { getImages } = storeToRefs(useImages());
const { addVariantToCart } = useCheckouts();
const route = useRoute();

// Prah dopravy zdarma vidno už na produkte, nie až v košíku.
const checkoutOptions = useCheckoutOptions();
const freeShipping = computed(() => {
    const methods = (checkoutOptions.getShippingMethods ?? [])
        .filter((method) => Number(method.free_from_price) > 0)
        .sort((a, b) => Number(a.free_from_price) - Number(b.free_from_price));
    return methods[0] ?? null;
});
if (!(checkoutOptions.getShippingMethods ?? []).length) {
    checkoutOptions.fetchShippingMethods().catch(() => {});
}
const messages = ref([]);
const currentImage = ref(0);

const selectedVariant = ref(null);
const quantity = ref(1);

const productLoaded = computed(() => String(getProduct.value.id) === String(route.params.productId));
const PLACEHOLDER_THUMB = "/web/images/product-placeholder.svg";
const loadError = ref(false);
const notFound = ref(false);
const onImgError = (event) => {
    if (event.target && event.target.src !== window.location.origin + PLACEHOLDER_THUMB) {
        event.target.src = PLACEHOLDER_THUMB;
    }
};
const selectedImage = computed(() => getImages.value?.[currentImage.value]?.path || getProduct.value.thumb || PLACEHOLDER_THUMB);

const minOrder = computed(() => Number(selectedVariant.value?.min_order ?? 1));
const activePrice = computed(() => Number(selectedVariant.value?.active_price ?? 0));
const basePrice = computed(() => Number(selectedVariant.value?.price ?? 0));
const discount = computed(() => discountPercent(selectedVariant.value));
const hasDiscount = computed(() => discount.value > 0);
const canBuy = computed(() => !!selectedVariant.value);
const madeToOrder = computed(() => !!getProduct.value.made_to_order);

// Popis chodí z administrácie ako HTML — pred v-html ho prečistíme.
// Starší text bez HTML značiek (číslovaný zoznam, rozmery) má zalomenia len ako nové riadky — premeníme ich na <br>.
const safeDescription = computed(() => {
    const raw = String(getProduct.value.description ?? '');
    const hasBlocks = /<(p|br|ul|ol|li|h2|h3)[\s>/]/i.test(raw);
    return sanitizeHtml(hasBlocks ? raw : raw.replace(/\r?\n/g, '<br>'));
});

const belowMinimum = computed(() => Number(quantity.value) < minOrder.value);

const unitText = (qty) => getProduct.value.unit_value || formatUnitName(qty);

// Jasná správa namiesto všeobecnej hlášky prehliadača.
const onQuantityInvalid = (event) => {
    const input = event.target;
    if (input.validity.rangeUnderflow || input.validity.valueMissing) {
        input.setCustomValidity(`Minimálny odber je ${minOrder.value} ${unitText(minOrder.value)}.`);
    } else if (input.validity.rangeOverflow) {
        input.setCustomValidity('Zadajte menšie množstvo alebo nás kontaktujte pri väčšej objednávke.');
    } else if (input.validity.stepMismatch || input.validity.badInput) {
        input.setCustomValidity('Zadajte celé číslo.');
    }
};

const orderTotal = computed(() => formatPrice(quantity.value * activePrice.value));
const minOrderTotal = computed(() => formatPrice(minOrder.value * activePrice.value));

const loadProduct = async (productId) => {
    currentImage.value = 0;
    messages.value = [];
    selectedVariant.value = null;
    loadError.value = false;
    notFound.value = false;
    try {
        await fetchProduct(productId);
        if (String(getProduct.value?.id) !== String(productId)) {
            notFound.value = true;
            applySeo({ title: "Produkt sa nenašiel", noindex: true });
        }
    } catch (error) {
        if (error?.response?.status === 404) {
            notFound.value = true;
            applySeo({ title: "Produkt sa nenašiel", noindex: true });
        } else {
            loadError.value = true;
        }
    }
};

const submitCart = () => {
    if (!selectedVariant.value) return;
    addVariantToCart(getProduct.value, selectedVariant.value, quantity.value);
    messages.value.push(quantity.value);
};

const onClickImage = (index) => {
    currentImage.value = index;
};

// Zmena variantu prepíše množstvo na jeho minimálny odber — každý variant
// môže mať iný (napr. veľké zástavy sa predávajú po jednej).
watch(selectedVariant, (variant) => {
    quantity.value = Number(variant?.min_order ?? 1);
});

// Produkt sa načítava asynchrónne, takže <head> sa dopĺňa až keď sú dáta k dispozícii.
// Popis staviame z variantov — ľudia hľadajú konkrétny rozmer („vlajka Slovenska 150x100“).
watch(
    () => productLoaded.value && getProduct.value.name,
    (name) => {
        if (!name) return;

        const product = getProduct.value;
        const path = `/product/${product.id}/show/${product.slug}`;
        const variantNames = (product.variants ?? [])
            .filter((variant) => variant.published && variant.name)
            .map((variant) => variant.name);

        const priceLabel = Number(product.price_from) > 0
            ? `${(product.variants ?? []).length > 1 ? "od " : ""}${formatDecimal(product.price_from)} € s DPH`
            : "";

        const description = [
            htmlToText(product.description),
            variantNames.length ? `Prevedenia: ${variantNames.slice(0, 6).join(", ")}.` : "",
            priceLabel ? `Cena ${priceLabel}.` : "",
            product.made_to_order
                ? "Vyrábame na zákazku."
                : (product.is_in_stock ? "Skladom, expedujeme ihneď." : ""),
        ]
            .filter(Boolean)
            .join(" ");

        applySeo({
            title: variantNames.length ? `${name} — ${variantNames[0]}` : name,
            description,
            image: product.images?.[0]?.path ?? product.thumb,
            path,
            type: "product",
        });

        // Organizácia musí byť na stránke prítomná, inak offers.seller odkazuje do prázdna.
        setJsonLd("organization", organizationJsonLd());
        setJsonLd("product", productJsonLd(product, path));
        setJsonLd(
            "breadcrumb",
            breadcrumbJsonLd([
                { name: "Domov", path: "/" },
                { name, path },
            ])
        );
    },
    { immediate: true }
);

watch(
    () => route.params.productId,
    (productId) => {
        if (productId) {
            loadProduct(productId);
        }
    },
    { immediate: true }
);

onUnmounted(() => {
    resetProduct();
});
</script>

<template>
    <BaseLayout>
        <template #main>
            <div class="col-span-12 px-3 pb-8 md:px-7">
                <nav class="mb-4 text-sm text-gray-500">
                    <router-link :to="{ name: 'public.index' }" class="hover:text-blue-700">
                        Produkty
                    </router-link>
                    <span class="mx-2">/</span>
                    <span class="text-gray-700">{{ productLoaded ? getProduct.name : '' }}</span>
                </nav>

                <!-- Na mobile: galéria → cena a Kúpiť → popis. Na desktope je karta s cenou vpravo cez oba riadky. -->
                <section v-if="productLoaded" class="grid gap-6 lg:grid-cols-12">
                    <div class="order-1 lg:col-span-7 lg:col-start-1 lg:row-start-1">
                        <div class="overflow-hidden rounded-md border border-gray-200 bg-white shadow-xs">
                            <div class="relative flex min-h-56 items-center justify-center bg-gray-50 p-4 md:min-h-96 md:p-8">
                                <img :src="selectedImage" @error="onImgError" :alt="getProduct.value?.name || getProduct.name" width="520" height="520"
                                    class="max-h-64 w-full object-contain md:max-h-[520px]" />
                                <DiscountBadge :percent="discount" large />
                            </div>
                        </div>

                        <div v-if="getImages.length > 1" class="mt-4 flex flex-wrap gap-3">
                            <button v-for="(image, index) in getImages" :key="image.id" type="button"
                                @click="onClickImage(index)"
                                class="h-20 w-20 overflow-hidden rounded-sm border bg-white p-1 shadow-xs hover:border-blue-500"
                                :class="currentImage === index ? 'border-blue-600 ring-2 ring-blue-200' : 'border-gray-200'"
                                :aria-label="`Zobraziť obrázok ${index + 1} z ${getImages.length}`"
                                :aria-pressed="currentImage === index">
                                <img :src="image.path" alt="" width="72" height="72" loading="lazy" class="h-full w-full object-contain" />
                            </button>
                        </div>
                    </div>

                    <div class="order-3 lg:col-span-7 lg:col-start-1 lg:row-start-2">
                        <section class="rounded-md border border-gray-200 bg-white p-5 shadow-xs">
                            <h2 class="mb-3 text-xl font-semibold text-gray-900">Popis tovaru</h2>
                            <div class="leading-7 text-gray-600">
                                <p v-if="!getProduct.description">Popis produktu pripravujeme.</p>
                                <div v-else class="product-description" v-html="safeDescription" />
                            </div>
                        </section>

                        <!-- Prehľad všetkých variantov: parametre aj skladová dostupnosť -->
                        <section v-if="(getProduct.variants ?? []).length > 1"
                            class="mt-6 overflow-hidden rounded-md border border-gray-200 bg-white shadow-xs">
                            <h2 class="border-b border-gray-100 px-5 py-3 text-xl font-semibold text-gray-900">
                                Prehľad prevedení
                            </h2>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200 text-sm">
                                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                                        <tr>
                                            <th class="px-5 py-2 text-left">Prevedenie</th>
                                            <th class="px-5 py-2 text-left">Kód</th>
                                            <th class="px-5 py-2 text-right">Cena s DPH</th>
                                            <th class="px-5 py-2 text-right">Dostupnosť</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100">
                                        <tr v-for="variant in getProduct.variants" :key="variant.id"
                                            :class="selectedVariant?.id === variant.id ? 'bg-blue-50/60' : ''">
                                            <td class="px-5 py-2 font-medium text-gray-900">{{ variant.name || '—' }}</td>
                                            <td class="px-5 py-2 font-mono text-xs text-gray-500">{{ variant.code }}</td>
                                            <td class="px-5 py-2 text-right font-semibold text-gray-900">
                                                {{ formatPrice(variant.active_price) }} €
                                            </td>
                                            <td class="px-5 py-2 text-right">
                                                <span v-if="madeToOrder"
                                                    class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-700">
                                                    na zákazku
                                                </span>
                                                <span v-else class="rounded-full px-2 py-0.5 text-xs font-semibold"
                                                    :class="variant.is_in_stock ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'">
                                                    {{ variant.is_in_stock ? 'skladom' : 'na objednávku' }}
                                                </span>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    </div>

                    <aside class="order-2 lg:col-span-5 lg:col-start-8 lg:row-span-2 lg:row-start-1">
                        <div class="sticky top-4 space-y-5">
                            <section class="rounded-md border border-gray-200 bg-white p-5 shadow-xs">
                                <div class="mb-4 border-b border-gray-200 pb-4">
                                    <p class="mb-2 text-sm font-semibold uppercase text-blue-800">
                                        Zástavy-vlajky.sk
                                    </p>
                                    <h1 class="text-3xl font-semibold leading-tight text-gray-900">
                                        {{ getProduct.name }}
                                    </h1>
                                </div>

                                <!-- Výber prevedenia -->
                                <div v-if="(getProduct.variants ?? []).length" class="mb-4 border-b border-gray-200 pb-4">
                                    <VariantPicker :variants="getProduct.variants" :made-to-order="madeToOrder" v-model="selectedVariant" />
                                    <p class="mt-2 text-xs text-gray-500">
                                        Neviete, či zvoliť vlajku alebo zástavu a aký rozmer?
                                        <router-link :to="{ name: 'public.advisor' }" class="font-medium text-blue-700 hover:underline">Pozrite si poradcu výberom</router-link>.
                                    </p>
                                </div>

                                <div v-if="selectedVariant" class="space-y-2 border-b border-gray-200 pb-4">
                                    <div class="flex items-end justify-between gap-4">
                                        <span class="text-sm text-gray-500">Cena s DPH</span>
                                        <div class="text-right">
                                            <span v-if="hasDiscount" class="mr-2 text-sm text-gray-500 line-through">
                                                {{ formatPrice(basePrice) }} €
                                            </span>
                                            <span class="text-3xl font-bold text-red-600">
                                                {{ formatPrice(activePrice) }} €
                                            </span>
                                        </div>
                                    </div>
                                    <div v-if="hasDiscount && selectedVariant.lowest_price_30d" class="text-right text-xs text-gray-600">
                                        Najnižšia cena za posledných 30 dní pred zľavou:
                                        <strong>{{ formatPrice(selectedVariant.lowest_price_30d) }} €</strong>
                                    </div>
                                    <div class="flex justify-between text-sm text-gray-500">
                                        <span>Cena bez DPH ({{ getProduct.vat }}%)</span>
                                        <span>{{ formatPrice(formatPriceWithoutVat(activePrice, getProduct.vat)) }} €</span>
                                    </div>
                                </div>

                                <p v-else class="rounded-sm bg-gray-50 p-3 text-sm text-gray-500">
                                    Tento produkt momentálne nemá dostupné prevedenie.
                                </p>

                                <form v-if="selectedVariant" class="mt-5" @submit.prevent="submitCart">
                                    <label class="mb-2 block text-sm font-semibold text-gray-700" for="input_order">
                                        Množstvo <RequiredMark />
                                    </label>
                                    <div class="flex gap-3">
                                        <input id="input_order" type="number" inputmode="numeric" v-model.number="quantity"
                                            class="w-28 rounded-sm border-gray-300 text-center"
                                            :min="minOrder" step="1" max="100000" required
                                            :aria-invalid="belowMinimum"
                                            aria-describedby="order_hint"
                                            @invalid="onQuantityInvalid" @input="$event.target.setCustomValidity('')" />
                                        <button :disabled="!canBuy"
                                            class="flex flex-1 items-center justify-center rounded-sm bg-blue-700 px-4 py-2 font-semibold text-white hover:bg-blue-800 disabled:cursor-not-allowed disabled:bg-gray-400">
                                            <kosikButton />
                                            <span class="ml-2">{{ canBuy ? 'Kúpiť' : 'Vypredané' }}</span>
                                        </button>
                                    </div>
                                </form>

                                <p v-if="selectedVariant" id="order_hint" class="mt-2 text-sm" :class="belowMinimum ? 'font-semibold text-red-600' : 'text-gray-500'" role="status">
                                    <template v-if="belowMinimum">
                                        Minimálny odber tohto prevedenia je {{ minOrder }} {{ unitText(minOrder) }}.
                                    </template>
                                    <template v-else-if="minOrder > 1">
                                        Minimálny odber: {{ minOrder }} {{ unitText(minOrder) }}.
                                    </template>
                                </p>

                                <div v-if="selectedVariant" class="mt-4 rounded-sm bg-blue-50 p-3 text-sm text-blue-900">
                                    <template v-if="minOrder > 1">
                                        <div class="flex justify-between">
                                            <span>Min. odber</span>
                                            <strong>{{ minOrder }} {{ getProduct.unit_value || 'ks' }}</strong>
                                        </div>
                                        <div class="mt-1 flex justify-between text-blue-700">
                                            <span>Minimálna objednávka</span>
                                            <span>{{ minOrderTotal }} €</span>
                                        </div>
                                    </template>
                                    <div class="flex justify-between" :class="minOrder > 1 ? 'mt-1' : ''">
                                        <span>Spolu za výber</span>
                                        <strong>{{ orderTotal }} € s DPH</strong>
                                    </div>
                                </div>

                                <div v-if="madeToOrder" class="mt-4 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950">
                                    <p class="font-semibold">Tovar vyrábame na zákazku</p>
                                    <p class="mt-1 text-xs">Potrebujete naceniť vlastný erb, logo alebo väčší počet kusov?</p>
                                    <router-link :to="{ name: 'sales.request' }" class="mt-2 inline-block text-sm font-semibold text-blue-800 underline hover:text-blue-950">
                                        Požiadať o cenovú ponuku →
                                    </router-link>
                                </div>

                                <router-link :to="{ name: 'public.cart.index' }">
                                    <transition-group enter-active-class="duration-300 ease-out"
                                        enter-from-class="transform opacity-0 scale-75"
                                        enter-to-class="opacity-100 scale-100"
                                        leave-active-class="transform duration-200 ease-in"
                                        leave-from-class="opacity-100 scale-100" leave-to-class="opacity-0 scale-75">
                                        <p v-for="(message, index) in messages" :key="index"
                                            class="mt-4 rounded-sm border border-green-500 bg-green-100 p-3 text-sm font-semibold text-green-800 shadow-xs">
                                            Do košíka ste vložili {{ message }} {{ getProduct.unit_value }}.
                                        </p>
                                    </transition-group>
                                </router-link>
                            </section>

                            <section class="grid gap-3 rounded-md border border-gray-200 bg-white p-5 text-sm text-gray-700 shadow-xs sm:grid-cols-3 lg:grid-cols-1">
                                <div>
                                    <div class="font-semibold text-gray-900">Overený predajca</div>
                                    <div class="text-gray-500">Špecializácia na vlajky a symboly.</div>
                                </div>
                                <div>
                                    <div class="font-semibold text-gray-900">Obciam a školám na faktúru</div>
                                    <div class="text-gray-500">Automaticky so splatnosťou 14 dní.</div>
                                </div>
                                <div>
                                    <div class="font-semibold text-gray-900">Rýchly nákup</div>
                                    <div class="text-gray-500">Košík si pamätá zvolené prevedenie.</div>
                                </div>
                            </section>

                            <p v-if="freeShipping" class="rounded-md border border-green-200 bg-green-50 p-3 text-sm text-green-800">
                                Doprava zdarma pri objednávke od <strong>{{ formatPrice(freeShipping.free_from_price) }} €</strong>
                                ({{ freeShipping.name }}).
                            </p>

                            <section class="rounded-md border border-gray-200 bg-white p-5 shadow-xs">
                                <kosik />
                            </section>

                        </div>
                    </aside>
                </section>

                <section v-else-if="notFound" class="rounded-md border border-slate-200 bg-white px-6 py-16 text-center shadow-xs">
                    <p class="text-sm font-semibold uppercase tracking-wide text-blue-800">Chyba 404</p>
                    <h1 class="mt-2 text-2xl font-semibold text-gray-900">Produkt sa nenašiel</h1>
                    <p class="mt-2 text-sm text-gray-600">Tento produkt už nie je v ponuke alebo adresa nie je správna.</p>
                    <router-link :to="{ name: 'public.index' }" class="mt-5 inline-flex items-center rounded-md bg-blue-800 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-900">
                        Späť do katalógu
                    </router-link>
                </section>

                <section v-else-if="loadError" role="alert" class="rounded-md border border-red-200 bg-red-50 px-6 py-16 text-center text-red-800">
                    <p class="mb-4">Produkt sa nepodarilo načítať. Skontrolujte pripojenie a skúste to znova.</p>
                    <button type="button" @click="loadProduct(route.params.productId)" class="rounded-md bg-blue-800 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-900">Skúsiť znova</button>
                </section>

                <section v-else class="grid gap-6 lg:grid-cols-12">
                    <div class="lg:col-span-7">
                        <div class="min-h-96 rounded-md border border-gray-200 bg-gray-50 shadow-xs"></div>
                    </div>
                    <aside class="lg:col-span-5">
                        <div class="rounded-md border border-gray-200 bg-white p-5 shadow-xs">
                            <div class="h-6 w-32 rounded-sm bg-gray-100"></div>
                            <div class="mt-4 h-10 w-3/4 rounded-sm bg-gray-100"></div>
                            <div class="mt-6 h-20 rounded-sm bg-gray-100"></div>
                        </div>
                    </aside>
                </section>
            </div>
        </template>
    </BaseLayout>
</template>

<style scoped>
/* Popis chodí ako HTML z editora — Tailwind resetuje nadpisy aj zoznamy. */
.product-description :deep(h2) { font-size: 1.125rem; font-weight: 600; margin: 0.9rem 0 0.4rem; }
.product-description :deep(h3) { font-size: 1rem; font-weight: 600; margin: 0.7rem 0 0.3rem; }
.product-description :deep(p) { margin: 0.5rem 0; }
.product-description :deep(ul) { list-style: disc; padding-left: 1.4rem; margin: 0.5rem 0; }
.product-description :deep(ol) { list-style: decimal; padding-left: 1.4rem; margin: 0.5rem 0; }
.product-description :deep(a) { color: #1d4ed8; text-decoration: underline; }
</style>
