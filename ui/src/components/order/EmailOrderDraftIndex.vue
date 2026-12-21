<script setup>
import { computed, onMounted, ref } from "vue";
import BaseLayout from "../layout/BaseLayout.vue";
import PageHeader from "../layout/page/pageHeader.vue";
import axiosInstance from "../../axiosInstance";
import useErrors from "../../store/StoreErrors";
import useFlash from "../../store/StoreFlash";
import router from "../../router";
import { formatFileSize } from "../../models/functions";
import { confirmDialog } from "../../models/confirmDialog";

// Prijaté e-maily: maily na obchod@ mimo vlákna objednávky, ktoré AI
// rozpoznala ako objednávku alebo dopyt na ponuku. Dopyty a úplné objednávky vznikli
// samy (záložka Vybavené), ostatné obsluha otvorí v košíku, doplní a odošle, alebo
// ich priradí k objednávke či ponuke, ku ktorej mail patrí.
const tabs = [
    { key: "open", label: "Na spracovanie" },
    { key: "created", label: "Vybavené" },
    { key: "other", label: "Nie sú objednávky" },
];
const statusLabels = {
    pending: "Spracúva sa",
    draft: "Návrh",
    failed: "Nespracované",
    created: "Vybavené",
    linked: "Priradené",
    not_order: "Nie je objednávka",
    dismissed: "Zahodené",
};
const customerLabels = { existing: "existujúci zákazník", new: "nový zákazník", ambiguous: "nejednoznačný zákazník" };

const tab = ref("open");
const drafts = ref([]);
const counts = ref({});
const loading = ref(false);
const detail = ref(null);
const busy = ref(false);
// Výber cieľa priradenia; null = zatvorený.
const targets = ref(null);
const search = ref("");

const load = async () => {
    loading.value = true;
    try {
        const { data } = await axiosInstance.get("/email-order-drafts", { params: { tab: tab.value } });
        drafts.value = data.data;
        counts.value = data.counts;
    } catch (e) {
        useErrors().setErrors(e);
    } finally {
        loading.value = false;
    }
};

const selectTab = (key) => {
    tab.value = key;
    detail.value = null;
    targets.value = null;
    load();
};

const open = async (draft) => {
    try {
        const { data } = await axiosInstance.get(`/email-order-drafts/${draft.id}`);
        detail.value = data.data;
        targets.value = null;
        search.value = "";
    } catch (e) {
        useErrors().setErrors(e);
    }
};

const loadTargets = async () => {
    const id = detail.value.id;
    try {
        const { data } = await axiosInstance.get(`/email-order-drafts/${id}/targets`, { params: { search: search.value || undefined } });
        if (detail.value?.id === id) targets.value = data.data;
    } catch (e) {
        useErrors().setErrors(e);
    }
};

const link = async (target) => {
    const what = target.type === "order" ? "objednávke" : "ponuke";
    const id = detail.value.id;
    const confirmed = await confirmDialog({
        title: `Priradiť e-mail k ${what} ${target.number}?`,
        message: "Presunie sa aj s prílohami do jej konverzácie.",
        confirmLabel: "Priradiť",
        tone: "primary",
    });
    if (!confirmed) return;
    busy.value = true;
    try {
        const { data } = await axiosInstance.post(`/email-order-drafts/${id}/link`, { type: target.type, id: target.id });
        if (detail.value?.id === id) {
            detail.value = data.data;
            targets.value = null;
        }
        useFlash().success("E-mail je priradený.");
        await load();
    } catch (e) {
        useErrors().setErrors(e);
    } finally {
        busy.value = false;
    }
};

const setStatus = async (status) => {
    busy.value = true;
    try {
        const { data } = await axiosInstance.patch(`/email-order-drafts/${detail.value.id}`, { status });
        detail.value = data.data;
        await load();
    } catch (e) {
        useErrors().setErrors(e);
    } finally {
        busy.value = false;
    }
};

const retry = async () => {
    busy.value = true;
    try {
        const { data } = await axiosInstance.post(`/email-order-drafts/${detail.value.id}/retry`);
        useFlash().success(data.message);
        detail.value = null;
        await load();
    } catch (e) {
        useErrors().setErrors(e);
    } finally {
        busy.value = false;
    }
};

// AI zaradila dopyt ako objednávku – vznikne cenová ponuka v stave „dopyt“.
const toQuote = async () => {
    busy.value = true;
    try {
        const { data } = await axiosInstance.post(`/email-order-drafts/${detail.value.id}/quote`);
        detail.value = data.data;
        useFlash().success(`Vznikla cenová ponuka ${data.data.quote.number}.`);
        await load();
    } catch (e) {
        useErrors().setErrors(e);
    } finally {
        busy.value = false;
    }
};

const download = async (attachment) => {
    try {
        const response = await axiosInstance.get(`/email-order-drafts/${detail.value.id}/attachments/${attachment.id}`, { responseType: "blob" });
        const url = URL.createObjectURL(response.data);
        const link = Object.assign(document.createElement("a"), { href: url, download: attachment.name });
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (e) {
        useErrors().setErrors(e);
    }
};

const openInCart = () => router.push({ path: "/kosik", query: { email: detail.value.id } });
const canCreate = computed(() => detail.value && !detail.value.order && !detail.value.quote && detail.value.preview);

onMounted(() => {
    document.title = "Prijaté e-maily";
    load();
});
</script>

<template>
    <BaseLayout>
        <template #main>
            <div class="page-body col-span-12">
                <PageHeader :item="{ title: 'Prijaté e-maily', buttonLink: { name: 'Späť', link: '/objednavky', icon: 'arrow-left' } }" />

                <div class="mb-4 flex flex-wrap gap-2" role="tablist">
                    <button v-for="item in tabs" :key="item.key" type="button" role="tab" :aria-selected="tab === item.key"
                        class="rounded-full border px-3 py-1 text-sm font-semibold"
                        :class="tab === item.key ? 'border-blue-700 bg-blue-700 text-white' : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50'"
                        @click="selectTab(item.key)">
                        {{ item.label }} <span class="ml-1 opacity-80">{{ counts[item.key] ?? 0 }}</span>
                    </button>
                </div>

                <div class="grid gap-4 lg:grid-cols-5">
                    <ul class="divide-y divide-gray-100 rounded-lg border border-gray-200 bg-white shadow-xs lg:col-span-2">
                        <li v-if="loading" class="p-4 text-sm text-gray-500">Načítavam…</li>
                        <li v-else-if="!drafts.length" class="p-4 text-sm text-gray-500">Žiadne e-maily.</li>
                        <li v-for="draft in drafts" v-else :key="draft.id">
                            <button type="button" class="block w-full px-4 py-3 text-left hover:bg-gray-50"
                                :class="detail?.id === draft.id ? 'bg-blue-50' : ''" @click="open(draft)">
                                <span class="flex items-baseline justify-between gap-2">
                                    <span class="truncate text-sm font-semibold text-gray-900">{{ draft.customer || draft.from_name || draft.from_email }}</span>
                                    <span class="shrink-0 text-xs text-gray-500">{{ draft.received_at }}</span>
                                </span>
                                <span class="block truncate text-xs text-gray-600">{{ draft.subject || '(bez predmetu)' }}</span>
                                <span class="mt-1 flex flex-wrap gap-2 text-xs">
                                    <span class="rounded-sm bg-gray-100 px-1.5 py-0.5 text-gray-700">{{ statusLabels[draft.status] }}</span>
                                    <span v-if="draft.items_count" class="text-gray-500">položky {{ draft.items_matched }}/{{ draft.items_count }}</span>
                                    <span v-if="draft.attachments_count" class="text-gray-500">📎 {{ draft.attachments_count }}</span>
                                    <span v-if="draft.order" class="font-semibold text-green-700">{{ draft.order.serial_number }}{{ draft.auto_created ? ' · automaticky' : '' }}</span>
                                    <span v-if="draft.quote" class="font-semibold text-violet-700">{{ draft.status === 'linked' ? 'ponuka' : 'dopyt' }} {{ draft.quote.number }}</span>
                                </span>
                            </button>
                        </li>
                    </ul>

                    <section v-if="detail" class="space-y-4 rounded-lg border border-gray-200 bg-white p-5 shadow-xs lg:col-span-3" aria-live="polite">
                        <div>
                            <h2 class="text-lg font-semibold text-gray-900">{{ detail.subject || '(bez predmetu)' }}</h2>
                            <p class="text-sm text-gray-600">{{ detail.from_name }} &lt;{{ detail.from_email }}&gt; · {{ detail.received_at }}</p>
                        </div>

                        <p v-if="detail.order" class="rounded-sm bg-green-50 px-3 py-2 text-sm text-green-800">
                            Objednávka
                            <router-link :to="`/objednavky/${detail.order.id}/show`" class="font-semibold underline">{{ detail.order.serial_number }}</router-link>
                            <template v-if="detail.status === 'linked'">&nbsp;– e-mail je {{ detail.auto_created ? 'automaticky ' : '' }}priradený do jej konverzácie.</template>
                            <template v-else>{{ detail.auto_created ? 'vznikla automaticky.' : 'vznikla z košíka.' }}</template>
                        </p>
                        <p v-else-if="detail.quote" class="rounded-sm bg-violet-50 px-3 py-2 text-sm text-violet-800">
                            <template v-if="detail.status === 'linked'">E-mail je {{ detail.auto_created ? 'automaticky ' : '' }}priradený do konverzácie ponuky</template>
                            <template v-else>Dopyt na cenovú ponuku – založená ponuka</template>
                            <router-link :to="`/predaj/ponuky/${detail.quote.id}`" class="font-semibold underline">{{ detail.quote.number }}</router-link>.
                        </p>
                        <p v-else-if="detail.error" class="rounded-sm bg-red-50 px-3 py-2 text-sm text-red-800">{{ detail.error }}</p>

                        <div v-if="detail.preview" class="rounded-sm border border-gray-200 p-3 text-sm">
                            <p class="font-semibold text-gray-800">
                                {{ detail.preview.customer.company || detail.preview.customer.name || 'Zákazník nerozpoznaný' }}
                                <span class="font-normal text-gray-500">— {{ customerLabels[detail.preview.customer_status] }}</span>
                            </p>
                            <ul class="mt-2 space-y-1">
                                <li v-for="(item, index) in detail.preview.items" :key="index" :class="item.cart ? 'text-gray-800' : 'text-amber-800'">
                                    <template v-if="item.cart">{{ item.cart.input_order }} × {{ item.cart.name }} — {{ item.cart.variant_name }}</template>
                                    <template v-else>{{ item.description }} — nespárované</template>
                                </li>
                            </ul>
                        </div>

                        <div v-if="detail.reasons.length && !detail.order && !detail.quote">
                            <h3 class="text-sm font-semibold text-gray-700">Prečo nevznikla automaticky</h3>
                            <ul class="mt-1 list-disc space-y-0.5 pl-5 text-sm text-amber-900">
                                <li v-for="reason in detail.reasons" :key="reason">{{ reason }}</li>
                            </ul>
                        </div>

                        <div>
                            <h3 class="text-sm font-semibold text-gray-700">Pôvodný e-mail</h3>
                            <pre class="mt-1 max-h-96 overflow-auto whitespace-pre-wrap rounded-sm bg-gray-50 p-3 font-sans text-sm text-gray-800">{{ detail.body }}</pre>
                        </div>

                        <div v-if="detail.attachments.length">
                            <h3 class="text-sm font-semibold text-gray-700">Prílohy</h3>
                            <ul class="mt-1 space-y-1 text-sm">
                                <li v-for="file in detail.attachments" :key="file.id">
                                    <button type="button" class="text-blue-700 underline" @click="download(file)">{{ file.name }}</button>
                                    <span class="text-gray-500"> · {{ formatFileSize(file.size) }}</span>
                                </li>
                            </ul>
                        </div>

                        <div v-if="!detail.order && !detail.quote" class="flex flex-wrap gap-2 border-t border-gray-100 pt-4">
                            <button type="button" :disabled="busy" :aria-expanded="targets !== null" class="rounded-sm border border-blue-700 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50 disabled:opacity-50" @click="targets === null ? loadTargets() : (targets = null)">Priradiť k objednávke / ponuke</button>
                            <button v-if="canCreate" type="button" :disabled="busy" class="rounded-sm bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-50" @click="openInCart">Otvoriť v košíku</button>
                            <button v-if="detail.preview" type="button" :disabled="busy" class="rounded-sm border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 disabled:opacity-50" @click="toQuote">Spracovať ako cenovú ponuku</button>
                            <button v-if="detail.status === 'not_order' || detail.status === 'failed' || !detail.preview" type="button" :disabled="busy" class="rounded-sm border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 disabled:opacity-50" @click="retry">Spracovať znova</button>
                            <button v-if="detail.status !== 'not_order'" type="button" :disabled="busy" class="rounded-sm border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 disabled:opacity-50" @click="setStatus('not_order')">Nie je objednávka</button>
                            <button v-if="detail.status === 'not_order' && detail.preview" type="button" :disabled="busy" class="rounded-sm border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 disabled:opacity-50" @click="setStatus('draft')">Vrátiť medzi návrhy</button>
                        </div>

                        <div v-if="targets !== null && !detail.order && !detail.quote" class="space-y-2 rounded-sm border border-blue-200 p-3">
                            <form class="flex gap-2" role="search" @submit.prevent="loadTargets">
                                <input v-model.trim="search" type="search" maxlength="100" aria-label="Hľadať objednávku alebo ponuku" placeholder="Číslo, firma, meno alebo e-mail" class="min-w-0 flex-1 rounded-sm border-gray-300 text-sm" />
                                <button type="submit" class="rounded-sm border border-gray-300 px-3 py-1.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">Hľadať</button>
                            </form>
                            <p v-if="!targets.length" class="text-sm text-gray-500">Nič sa nenašlo. Skúste hľadať podľa čísla alebo názvu.</p>
                            <ul v-else class="divide-y divide-gray-100">
                                <li v-for="target in targets" :key="target.type + target.id" class="flex items-center justify-between gap-3 py-2 text-sm">
                                    <span class="min-w-0">
                                        <router-link :to="target.type === 'order' ? `/objednavky/${target.id}/show` : `/predaj/ponuky/${target.id}`" class="font-semibold text-blue-700 underline">{{ target.type === 'order' ? 'Objednávka' : 'Ponuka' }} {{ target.number }}</router-link>
                                        <span class="block truncate text-xs text-gray-600">{{ target.customer }} · {{ target.date }} · {{ target.reason }}</span>
                                    </span>
                                    <button type="button" :disabled="busy" class="shrink-0 rounded-sm bg-blue-700 px-3 py-1.5 font-semibold text-white hover:bg-blue-800 disabled:opacity-50" @click="link(target)">Priradiť</button>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>
            </div>
        </template>
    </BaseLayout>
</template>
