<script setup>
import { computed, ref } from "vue";
import { useNotices } from "../../../store/StoreNotices";
import useOrders from "../../../store/StoreOrders";
import SpinnerButton from "../../icons/spinnerButton.vue";
import loadingStore from "../../../store/StoreLoading";
import ShippingDialog from "./ShippingDialog.vue";

const props = defineProps(["shipping", "order"]);

const { storeShippingNotice } = useNotices();
const { fetchOrders } = useOrders();
const notifyCustomer = ref(true);
const showNoticeModal = ref(false);
const dispatchShipping = ref(null);

const notices = computed(() => props.shipping?.notices ?? []);
// Notifikácia emailom môže prísť aj dodatočne, preto ju hľadáme naprieč záznamami.
const emailNotice = computed(() => notices.value.find((notice) => notice.notice === (props.shipping?.is_preparing ? "preparation_email" : "email")) ?? null);
const lastNotice = computed(() => notices.value.filter(n => props.shipping?.is_preparing || n.notice !== "preparation_email").at(-1) ?? null);

const stateTitle = computed(() => {
    const shipping = props.shipping;
    const state = shipping.is_preparing
        ? `DL #${shipping.id} vystavený ${shipping.created_at}, odoslanie ešte nebolo potvrdené`
        : `DL #${shipping.id} odoslaný ${shipping.dispatched_at}`;
    const mail = shipping.is_preparing ? "e-mail o príprave" : "e-mail o odoslaní";
    return emailNotice.value
        ? `${state} – ${mail} odoslaný ${emailNotice.value.created_at_human}`
        : `${state} – ${mail} neodoslaný`;
});

// Pripravený DL otvorí rovnaké potvrdenie odoslania ako „Potvrdiť odoslanie“ v detaile objednávky.
const canDispatch = computed(() => !!(props.shipping?.is_preparing && !props.order?.isStorned && props.order?.permissions?.ship?.allowed));

const onClickShipping = () => {
    if (canDispatch.value) {
        dispatchShipping.value = props.shipping;
        return;
    }
    notifyCustomer.value = !emailNotice.value;
    showNoticeModal.value = true;
};

const closeNoticeModal = () => { showNoticeModal.value = false; };

const saveNotice = async (notifyType) => {
    await storeShippingNotice(props.shipping, { notifyType });
    await fetchOrders();
    closeNoticeModal();
};

const confirmNotice = () => saveNotice(notifyCustomer.value ? "email" : "none");

const onDispatched = async () => {
    dispatchShipping.value = null;
    await fetchOrders();
};
</script>

<template>
    <div v-if="shipping">
        <!-- Klikateľná je celá pilulka (min. 28 px), nie len text. -->
        <button type="button" @click="onClickShipping"
            :title="stateTitle"
            :aria-label="stateTitle"
            :class="shipping.is_preparing
                ? 'text-sky-700 hover:text-sky-900'
                : (emailNotice ? 'text-green-700 hover:text-green-900' : 'text-gray-600 hover:text-gray-800')"
            class="inline-flex min-h-7 cursor-pointer items-center gap-1 rounded-sm border border-gray-200 bg-white px-2 py-1 shadow-xs hover:bg-gray-50">
            <!-- package with ribbon icon (tovar zabalený/expedovaný, prepravca ešte neprevzal) -->
            <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round">
                <path d="M20 12v9a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-9"/>
                <rect x="2" y="7" width="20" height="5" rx="1"/>
                <path d="M12 22V7"/>
                <path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/>
                <path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/>
            </svg>
            <!-- Stav dodacieho listu vždy slovom — samotný čas notifikácie vyzeral ako čas odoslania zásielky. -->
            <span class="text-xs font-semibold">{{ shipping.is_preparing ? "Čaká na expedíciu" : "Odoslané" }}</span>
        </button>
        <!-- Čas vystavenia DL, po potvrdení čas odoslania — rovnako ako čas pod stavom objednávky. -->
        <div class="mt-2 text-xs text-gray-500">{{ shipping.state_at_human }}</div>
    </div>

    <Teleport to="body">
        <div v-if="showNoticeModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
            <div class="w-full max-w-sm rounded-sm bg-white p-5 shadow-lg">
                <h3 class="mb-3 text-lg font-semibold text-gray-800">{{ shipping.is_preparing ? "Notifikácia prípravy zásielky" : "Notifikácia odoslania" }}</h3>

                <template v-if="emailNotice">
                    <p class="mb-5 text-sm text-gray-600">
                        {{ shipping.is_preparing ? "Informácia o príprave zásielky" : "Informácia o odoslaní" }} už bola zákazníkovi odoslaná
                        <span class="font-semibold">{{ emailNotice.created_at_human }}</span>.
                    </p>
                    <div class="flex justify-end">
                        <button type="button" @click="closeNoticeModal"
                            class="rounded-sm bg-gray-200 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-300">
                            Zavrieť
                        </button>
                    </div>
                </template>

                <template v-else-if="lastNotice">
                    <p class="mb-5 text-sm text-gray-600">
                        {{ shipping.is_preparing ? "Príprava zásielky bola zaznamenaná" : "Odoslanie bolo zaznamenané" }} <span class="font-semibold">{{ lastNotice.created_at_human }}</span>
                        bez emailu zákazníkovi.
                    </p>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="closeNoticeModal"
                            class="rounded-sm bg-gray-200 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-300">
                            Zavrieť
                        </button>
                        <button type="button" @click="saveNotice('email')"
                            :disabled="loadingStore.isLoading"
                            class="inline-flex items-center gap-2 rounded-sm bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50">
                            <SpinnerButton v-if="loadingStore.isLoading" />
                            Odoslať email
                        </button>
                    </div>
                </template>

                <template v-else>
                    <p class="mb-4 text-sm text-gray-600">
                        {{ shipping.is_preparing ? "Dodací list je vystavený, zásielka čaká na odoslanie. Odoslať zákazníkovi e-mail o príprave zásielky?" : "Zásielka bola odoslaná. Odoslať zákazníkovi potvrdenie?" }}
                    </p>
                    <label class="mb-5 flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" v-model="notifyCustomer" class="rounded-sm" />
                        Poslať email zákazníkovi
                    </label>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="closeNoticeModal"
                            class="rounded-sm bg-gray-200 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-300">
                            Zrušiť
                        </button>
                        <button type="button" @click="confirmNotice"
                            :disabled="loadingStore.isLoading"
                            class="inline-flex items-center gap-2 rounded-sm bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50">
                            <SpinnerButton v-if="loadingStore.isLoading" />
                            Potvrdiť
                        </button>
                    </div>
                </template>
            </div>
        </div>
    </Teleport>

    <ShippingDialog v-if="order" :order="order" :shipping="dispatchShipping"
        @close="dispatchShipping = null" @done="onDispatched" />
</template>
