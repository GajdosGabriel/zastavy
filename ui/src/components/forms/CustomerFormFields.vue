<script setup lang="ts">
import { ref, computed, watch, onBeforeUnmount, getCurrentInstance } from "vue";
import { storeToRefs } from "pinia";
import axiosInstance from "../../axiosInstance";
import useCustomers from "../../store/StoreCustomers";
import FormInput from "./FormInput.vue";
import RequiredMark from "./RequiredMark.vue";
import FieldHint from "./FieldHint.vue";
import { CUSTOMER_TYPES } from "../../constants";

const props = withDefaults(defineProps<{
    fieldErrors?: Record<string, string>;
    highlightRequired?: boolean;
    requiredFields?: string[];
    withStatus?: boolean;
    // Typ zákazníka (obec, škola, firma, osoba) — len v administrácii.
    withType?: boolean;
    hideCompany?: boolean;
    // Interná poznámka — len v administrácii, checkout ju neukazuje.
    withNote?: boolean;
    // Checkout posiela zákazníka vnorene (chyby „customer.email"),
    // administrácia priamo („email") — tam sa predpona vypína.
    errorPrefix?: string;
}>(), {
    withNote: false,
    errorPrefix: "customer.",
    fieldErrors: () => ({}),
    highlightRequired: false,
    requiredFields: () => [],
    withStatus: false,
    withType: false,
    hideCompany: false,
});

const customersStore = useCustomers();
const { getCustomer, getStatuses } = storeToRefs(customersStore);
const { findCustomerByIco } = customersStore;

// Nový zákazník typ ešte nemá — prázdna voľba ho nechá určiť serveru.
const customerType = computed({
    get: () => getCustomer.value?.type ?? "",
    set: (value: string) => { getCustomer.value.type = value || null; },
});

const isSearchingCompany = ref(false);
const icoSearchMessage = ref("");
const icoSearchInput = ref("");

// Unikátne id, aby sa label viazal na vstup aj pri viacerých formulároch na stránke.
const uid = `cust-${getCurrentInstance()?.uid ?? 0}`;
const fid = (field: string) => `${uid}-${field}`;

const isRequired = (field: string) => props.requiredFields.includes(field);

const isMissing = (field: string) =>
    props.highlightRequired && isRequired(field) && !String(getCustomer.value?.[field] ?? "").trim();

const fieldError = (field: string) => {
    const err = props.fieldErrors?.[`customer.${field}`] ?? props.fieldErrors?.[field];
    return Array.isArray(err) ? err[0] : (err ?? "");
};

// Kľúč, pod ktorým chybu drží StoreErrors — písaním do poľa sa z neho zmaže.
const errorKey = (field: string) => `${props.errorPrefix}${field}`;

const icoValidationError = () => {
    const ico = String(getCustomer.value?.ico ?? "");
    if (/[^\d\s]/.test(ico)) {
        return "IČO smie obsahovať len číslice.";
    }
    if (ico.replace(/\D/g, "").length > 8) {
        return "IČO môže mať maximálne 8 číslic.";
    }
    return fieldError("ico");
};

// Predvolene sa hľadá podľa IČO; keď ho človek nepozná, prepne na názov.
type SearchMode = "ico" | "name";
const searchMode = ref<SearchMode>("ico");
const nameResults = ref<{ ico: string; company: string; city: string; status: string; source: string }[]>([]);

const setSearchMode = (mode: SearchMode) => {
    if (searchMode.value === mode) return;
    searchMode.value = mode;
    icoSearchInput.value = "";
    icoSearchMessage.value = "";
    nameResults.value = [];
};

const icoSearchValidationError = () => {
    if (searchMode.value === "ico" && String(icoSearchInput.value).length > 8) {
        return "IČO môže mať maximálne 8 číslic.";
    }
    return "";
};

const stripDigits = (val: unknown) => String(val ?? "").replace(/\D/g, "");

watch(icoSearchInput, (val) => {
    if (searchMode.value !== "ico") return;
    const cleaned = stripDigits(val);
    if (cleaned !== val) icoSearchInput.value = cleaned;
}, { flush: "sync" });

/**
 * Živá kontrola vyplnených údajov.
 *
 * Tie isté pravidlá, aké po uložení použije post-kontrola — len tu ich človek
 * vidí, kým je pri formulári a údaje pozná. Doteraz sme chyby len zbierali:
 * IČO v poli „Názov firmy" aj DIČ ako pomlčka prišli práve odtiaľto.
 *
 * Rada, nie prekážka: uloženie neblokuje (to robí validácia na serveri),
 * len ukáže, čo je podozrivé, a ponúkne opravený tvar.
 */
const hints = ref<Record<string, { severity: string; message: string; suggested: string | null }[]>>({});
const CHECKED_FIELDS = ["name", "company", "email", "phone", "street", "postcode", "city", "ico", "dic", "ic_dic"];

let checkTimer: ReturnType<typeof setTimeout> | undefined;

const runCheck = async () => {
    const payload: Record<string, unknown> = {};
    CHECKED_FIELDS.forEach((field) => {
        payload[field] = getCustomer.value?.[field] ?? null;
    });

    try {
        const response = await axiosInstance.post("/customer-check", payload);
        hints.value = response.data.data || {};
    } catch (e) {
        // Kontrola je pomôcka. Keď endpoint neodpovie, formulár funguje ďalej
        // a chybu nájde post-kontrola po uložení.
        hints.value = {};
    }
};

// Odklad, nech sa nevolá na každý stlačený kláves.
watch(
    () => CHECKED_FIELDS.map((field) => getCustomer.value?.[field]).join("|"),
    () => {
        clearTimeout(checkTimer);
        checkTimer = setTimeout(runCheck, 600);
    }
);

onBeforeUnmount(() => clearTimeout(checkTimer));

// Kým pri poli svieti chyba zo servera, rada hovorí to isté druhýkrát —
// necháva sa len tá, ktorá ponúka opravený tvar.
const hintFor = (field: string) => {
    const hint = hints.value[field]?.[0] ?? null;
    return hint && !hint.suggested && fieldError(field) ? null : hint;
};

const applyHint = (field: string) => {
    const hint = hintFor(field);

    if (hint?.suggested) {
        getCustomer.value[field] = hint.suggested;
        // Stará rada patrila k pôvodnej hodnote — nech nevisí, kým dobehne nová kontrola.
        delete hints.value[field];
        clearTimeout(checkTimer);
        runCheck();
    }
};

const fillByIco = async (ico: string) => {
    isSearchingCompany.value = true;
    getCustomer.value.ico = ico;

    try {
        await findCustomerByIco();
        icoSearchMessage.value = "Údaje firmy boli doplnené.";
    } catch (error: any) {
        icoSearchMessage.value = error.response?.data?.message || error.message || "Firmu sa nepodarilo nájsť.";
    } finally {
        icoSearchInput.value = "";
        isSearchingCompany.value = false;
    }
};

const searchByName = async () => {
    const q = String(icoSearchInput.value).trim();
    if (q.length < 3) {
        icoSearchMessage.value = "Zadajte aspoň 3 znaky názvu.";
        return;
    }

    isSearchingCompany.value = true;
    try {
        const response = await axiosInstance.get("/company-search", { params: { q } });
        nameResults.value = response.data.data || [];
        if (!nameResults.value.length) {
            icoSearchMessage.value = "Žiadna firma s takým názvom sa nenašla.";
        }
    } catch (error: any) {
        icoSearchMessage.value = error.response?.data?.message || "Vyhľadávanie sa nepodarilo.";
    } finally {
        isSearchingCompany.value = false;
    }
};

const pickNameResult = async (ico: string) => {
    nameResults.value = [];
    icoSearchMessage.value = "";
    await fillByIco(ico);
};

const onEnterCustomerIco = async () => {
    const ico = stripDigits(getCustomer.value?.ico);
    if (ico.length < 6) return;
    icoSearchMessage.value = "";
    nameResults.value = [];
    await fillByIco(ico);
};

const onClickIco = async () => {
    icoSearchMessage.value = "";
    nameResults.value = [];
    if (icoSearchValidationError()) return;

    if (searchMode.value === "name") {
        await searchByName();
        return;
    }

    await fillByIco(icoSearchInput.value);
};
</script>

<template>
    <!-- Súkromná osoba (hideCompany): firemné vyhľadávanie ani IČO/DIČ nemajú zmysel, ostáva len akcia obsluhy -->
    <div v-if="hideCompany && $slots['quick-fill-action']" class="mb-4 flex justify-end">
        <slot name="quick-fill-action" />
    </div>

    <!-- IČO vyhľadávanie -->
    <div v-if="!hideCompany" class="mb-6 rounded-lg border border-blue-100 bg-blue-50 p-4">
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-3">
                <label for="ico-search" class="block text-sm font-semibold text-blue-900">
                    Rýchle doplnenie — vyhľadajte firmu podľa {{ searchMode === "ico" ? "IČO" : "názvu" }}
                </label>
                <div class="inline-flex overflow-hidden rounded-md border border-blue-200 text-xs font-semibold" role="group" aria-label="Hľadať podľa">
                    <button
                        type="button"
                        :aria-pressed="searchMode === 'ico'"
                        :class="searchMode === 'ico' ? 'bg-blue-600 text-white' : 'bg-white text-blue-800 hover:bg-blue-100'"
                        class="px-3 py-1 transition"
                        @click="setSearchMode('ico')"
                    >IČO</button>
                    <button
                        type="button"
                        :aria-pressed="searchMode === 'name'"
                        :class="searchMode === 'name' ? 'bg-blue-600 text-white' : 'bg-white text-blue-800 hover:bg-blue-100'"
                        class="border-l border-blue-200 px-3 py-1 transition"
                        @click="setSearchMode('name')"
                    >Názov</button>
                </div>
            </div>
            <slot name="quick-fill-action" />
        </div>
        <div class="flex gap-2">
            <FormInput
                v-model="icoSearchInput"
                id="ico-search"
                autocomplete="off"
                :placeholder="searchMode === 'ico' ? 'IČO organizácie' : 'Názov firmy, obce, školy…'"
                :inputmode="searchMode === 'ico' ? 'numeric' : 'text'"
                :pattern="searchMode === 'ico' ? '[0-9]*' : undefined"
                :invalid="!!icoSearchValidationError()"
                @keyup.enter="onClickIco"
            />
            <button
                type="button"
                @click="onClickIco"
                :disabled="isSearchingCompany"
                class="whitespace-nowrap rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-blue-700 disabled:bg-gray-400"
            >
                {{ isSearchingCompany ? "Hľadám..." : "Vyhľadať firmu" }}
            </button>
        </div>
        <p v-if="icoSearchValidationError()" class="mt-2 text-xs font-semibold text-red-600">{{ icoSearchValidationError() }}</p>
        <p v-if="icoSearchMessage" class="mt-2 text-xs text-blue-700">{{ icoSearchMessage }}</p>
        <ul v-if="nameResults.length" class="mt-2 max-h-72 divide-y divide-blue-100 overflow-y-auto rounded-lg border border-blue-200 bg-white">
            <li v-for="item in nameResults" :key="item.source + item.ico">
                <button
                    type="button"
                    class="flex w-full items-start justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-blue-50 disabled:opacity-50"
                    :disabled="isSearchingCompany"
                    @click="pickNameResult(item.ico)"
                >
                    <span>
                        <span class="font-semibold text-gray-900">{{ item.company }}</span>
                        <span class="block text-xs text-gray-500">
                            IČO {{ item.ico }}<template v-if="item.city"> · {{ item.city }}</template>
                            <span v-if="item.status && item.status !== 'aktívna'" class="font-semibold text-red-600"> · {{ item.status }}</span>
                        </span>
                    </span>
                    <span v-if="item.source === 'database'" class="shrink-0 rounded-sm bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-800">náš zákazník</span>
                </button>
            </li>
        </ul>
    </div>

    <!-- Polia -->
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div v-if="!hideCompany" class="sm:col-span-2 lg:col-span-3">
            <label :for="fid('company')" class="mb-1.5 block text-sm font-semibold text-gray-700">
                Názov firmy <RequiredMark v-if="isRequired('company')" />
            </label>
            <FormInput v-model="getCustomer.company" :id="fid('company')" autocomplete="organization" maxlength="200" :required="isRequired('company')" :invalid="isMissing('company')" :error="fieldError('company')" placeholder="Názov firmy" :field-key="errorKey('company')" />
            <FieldHint :hint="hintFor('company')" @apply="applyHint('company')" />
        </div>
        <div>
            <label :for="fid('street')" class="mb-1.5 block text-sm font-semibold text-gray-700">
                Ulica a číslo <RequiredMark v-if="isRequired('street')" />
            </label>
            <FormInput v-model="getCustomer.street" :id="fid('street')" autocomplete="street-address" maxlength="250" :required="isRequired('street')" :invalid="isMissing('street')" :error="fieldError('street')" placeholder="Ulica a číslo" :field-key="errorKey('street')" />
            <FieldHint :hint="hintFor('street')" @apply="applyHint('street')" />
        </div>
        <div>
            <label :for="fid('postcode')" class="mb-1.5 block text-sm font-semibold text-gray-700">
                PSČ <RequiredMark v-if="isRequired('postcode')" />
            </label>
            <FormInput v-model="getCustomer.postcode" :id="fid('postcode')" autocomplete="postal-code" maxlength="10" inputmode="numeric" :required="isRequired('postcode')" :invalid="isMissing('postcode')" :error="fieldError('postcode')" placeholder="PSČ" :field-key="errorKey('postcode')" />
            <FieldHint :hint="hintFor('postcode')" @apply="applyHint('postcode')" />
        </div>
        <div>
            <label :for="fid('city')" class="mb-1.5 block text-sm font-semibold text-gray-700">
                Mesto <RequiredMark v-if="isRequired('city')" />
            </label>
            <FormInput v-model="getCustomer.city" :id="fid('city')" autocomplete="address-level2" maxlength="100" :required="isRequired('city')" :invalid="isMissing('city')" :error="fieldError('city')" placeholder="Mesto" :field-key="errorKey('city')" />
            <FieldHint :hint="hintFor('city')" @apply="applyHint('city')" />
        </div>
        <div>
            <label :for="fid('name')" class="mb-1.5 block text-sm font-semibold text-gray-700">
                Kontaktné meno <RequiredMark v-if="isRequired('name')" />
            </label>
            <FormInput v-model="getCustomer.name" :id="fid('name')" autocomplete="name" maxlength="150" :required="isRequired('name')" :invalid="isMissing('name')" :error="fieldError('name')" placeholder="Meno kontaktnej osoby" :field-key="errorKey('name')" />
            <FieldHint :hint="hintFor('name')" @apply="applyHint('name')" />
        </div>
        <div>
            <label :for="fid('email')" class="mb-1.5 block text-sm font-semibold text-gray-700">
                Email <RequiredMark v-if="isRequired('email')" />
            </label>
            <FormInput v-model="getCustomer.email" :id="fid('email')" autocomplete="email" maxlength="150" :required="isRequired('email')" type="email" :invalid="isMissing('email') || !!fieldError('email')" :error="fieldError('email')" placeholder="Email" :field-key="errorKey('email')" />
            <FieldHint :hint="hintFor('email')" @apply="applyHint('email')" />
        </div>
        <div>
            <label :for="fid('phone')" class="mb-1.5 block text-sm font-semibold text-gray-700">
                Telefón <RequiredMark v-if="isRequired('phone')" />
            </label>
            <FormInput v-model="getCustomer.phone" :id="fid('phone')" autocomplete="tel" maxlength="40" type="tel" :required="isRequired('phone')" :invalid="isMissing('phone')" :error="fieldError('phone')" placeholder="Telefón" :field-key="errorKey('phone')" />
            <FieldHint :hint="hintFor('phone')" @apply="applyHint('phone')" />
        </div>
        <div v-if="!hideCompany">
            <label :for="fid('ico')" class="mb-1.5 block text-sm font-semibold text-gray-700">IČO</label>
            <FormInput v-model="getCustomer.ico" :id="fid('ico')" autocomplete="off" maxlength="10" :field-key="errorKey('ico')" :invalid="!!icoValidationError()" :error="icoValidationError()" inputmode="numeric" placeholder="IČO" @keyup.enter.prevent="onEnterCustomerIco" />
            <FieldHint :hint="hintFor('ico')" @apply="applyHint('ico')" />
        </div>
        <div v-if="!hideCompany">
            <label :for="fid('dic')" class="mb-1.5 block text-sm font-semibold text-gray-700">DIČ</label>
            <FormInput v-model="getCustomer.dic" :id="fid('dic')" autocomplete="off" maxlength="20" inputmode="numeric" :invalid="!!fieldError('dic')" :error="fieldError('dic')" placeholder="DIČ" :field-key="errorKey('dic')" />
            <FieldHint :hint="hintFor('dic')" @apply="applyHint('dic')" />
        </div>
        <div v-if="!hideCompany">
            <label :for="fid('ic_dic')" class="mb-1.5 block text-sm font-semibold text-gray-700">IČ DPH</label>
            <FormInput v-model="getCustomer.ic_dic" :id="fid('ic_dic')" autocomplete="off" maxlength="20" :invalid="!!fieldError('ic_dic')" :error="fieldError('ic_dic')" placeholder="IČ DPH" :field-key="errorKey('ic_dic')" />
            <FieldHint :hint="hintFor('ic_dic')" @apply="applyHint('ic_dic')" />
        </div>

        <div v-if="withNote" class="sm:col-span-2 lg:col-span-3">
            <label :for="fid('note')" class="mb-1.5 block text-sm font-semibold text-gray-700">Interná poznámka</label>
            <FormInput v-model="getCustomer.note" :id="fid('note')" autocomplete="off" maxlength="255" :invalid="!!fieldError('note')" :error="fieldError('note')" placeholder="Vidí ju len personál — napr. fakturovať až po dodaní" :field-key="errorKey('note')" />
        </div>

        <div v-if="withType" class="sm:col-span-2 lg:col-span-3">
            <label :for="fid('type')" class="mb-1.5 block text-sm font-semibold text-gray-700">Typ zákazníka</label>
            <select
                v-model="customerType"
                :id="fid('type')"
                class="w-full rounded-lg border px-3 py-2 text-sm focus:outline-hidden focus:ring-1"
                :class="fieldError('type')
                    ? 'border-red-500 bg-red-50 ring-1 ring-red-500'
                    : 'border-gray-300 focus:border-blue-500 focus:ring-blue-500'"
            >
                <!-- Prázdna voľba = typ určí server podľa názvu a IČO. -->
                <option v-if="!getCustomer.id || !getCustomer.type" value="">Určiť automaticky</option>
                <option v-for="type in CUSTOMER_TYPES" :key="type.value" :value="type.value">
                    {{ type.label }}
                </option>
            </select>
            <p v-if="fieldError('type')" class="mt-1 text-xs font-semibold text-red-600">{{ fieldError('type') }}</p>
        </div>

        <div v-if="withStatus && getCustomer.status" class="sm:col-span-2 lg:col-span-3">
            <label class="mb-1.5 block text-sm font-semibold text-gray-700">Status <RequiredMark /></label>
            <select
                v-model="getCustomer.status.value"
                required
                class="w-full rounded-lg border px-3 py-2 text-sm focus:outline-hidden focus:ring-1"
                :class="fieldError('status')
                    ? 'border-red-500 bg-red-50 ring-1 ring-red-500'
                    : 'border-gray-300 focus:border-blue-500 focus:ring-blue-500'"
            >
                <option v-for="status in getStatuses" :key="status.value" :value="status.value">
                    {{ status.label }}
                </option>
            </select>
            <p v-if="fieldError('status')" class="mt-1 text-xs font-semibold text-red-600">{{ fieldError('status') }}</p>
        </div>
    </div>
</template>
