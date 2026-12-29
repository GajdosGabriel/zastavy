<script setup lang="ts">
import { onMounted, computed } from 'vue';
import { storeToRefs } from 'pinia';
import BaseLayout from '../layout/BaseLayout.vue';
import { useCheckoutOptions } from '../../store/StoreCheckoutOptions';
import { formatPrice } from '../../models/functions';

const options = useCheckoutOptions();
const { getShippingMethods, getPaymentMethods } = storeToRefs(options);

onMounted(() => {
    options.fetchShippingMethods().catch(() => {});
    options.fetchPaymentMethods().catch(() => {});
});

const freeFrom = computed(() => {
    const list = [...(getShippingMethods.value ?? [])]
        .filter((m) => Number(m.free_from_price) > 0)
        .sort((a, b) => Number(a.free_from_price) - Number(b.free_from_price));
    return list[0] ?? null;
});
</script>

<template>
    <BaseLayout>
        <template #main>
            <section class="col-span-12 px-4 pb-10 sm:px-7">
                <div class="overflow-hidden rounded-md border border-slate-200 bg-white shadow-xs">
                    <div class="bg-blue-900 px-5 py-8 text-white sm:px-8">
                        <p class="text-sm font-semibold uppercase tracking-wide text-blue-100">Zástavy-vlajky.sk</p>
                        <h1 class="mt-2 text-3xl font-semibold sm:text-4xl">Doprava a platba</h1>
                        <p class="mt-3 max-w-3xl text-base leading-7 text-blue-50">
                            Prehľad spôsobov doručenia, cien a možností úhrady. Obecným úradom, mestám a školám
                            posielame tovar automaticky na faktúru so splatnosťou 14 dní.
                        </p>
                    </div>

                    <div class="space-y-8 p-5 text-slate-700 leading-7 sm:p-8">
                        <div v-if="freeFrom" class="rounded-md border border-green-200 bg-green-50 p-4 text-sm text-green-900">
                            <strong>Doprava zdarma</strong> pri objednávke od <strong>{{ formatPrice(freeFrom.free_from_price) }} € s DPH</strong> ({{ freeFrom.name }}).
                        </div>

                        <section>
                            <h2 class="mb-3 text-xl font-semibold text-slate-900">Spôsoby dopravy</h2>
                            <div v-if="getShippingMethods.length" class="overflow-x-auto rounded-md border border-slate-200">
                                <table class="min-w-full divide-y divide-slate-200 text-sm">
                                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600">
                                        <tr>
                                            <th class="px-4 py-3 text-left">Dopravca / spôsob</th>
                                            <th class="px-4 py-3 text-right">Cena s DPH</th>
                                            <th class="px-4 py-3 text-right">Doprava zdarma</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 bg-white">
                                        <tr v-for="method in getShippingMethods" :key="method.id">
                                            <td class="px-4 py-3 font-medium text-slate-900">{{ method.name }}</td>
                                            <td class="px-4 py-3 text-right font-semibold text-slate-900">{{ formatPrice(method.price) }} €</td>
                                            <td class="px-4 py-3 text-right text-green-700">
                                                {{ Number(method.free_from_price) > 0 ? `od ${formatPrice(method.free_from_price)} €` : '—' }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <p v-else class="text-sm text-slate-500">Aktuálne ceny dopravy sa zobrazujú v košíku.</p>
                            <p class="mt-3 text-sm text-slate-600">
                                Objednávky skladového tovaru prijaté do 10:00 expedujeme spravidla v ten istý pracovný deň.
                                Doručenie Slovenskou poštou alebo kuriérom trvá zvyčajne 2 – 3 pracovné dni.
                            </p>
                        </section>

                        <section>
                            <h2 class="mb-3 text-xl font-semibold text-slate-900">Spôsoby platby</h2>
                            <div v-if="getPaymentMethods.length" class="overflow-x-auto rounded-md border border-slate-200">
                                <table class="min-w-full divide-y divide-slate-200 text-sm">
                                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600">
                                        <tr>
                                            <th class="px-4 py-3 text-left">Spôsob úhrady</th>
                                            <th class="px-4 py-3 text-right">Poplatok s DPH</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 bg-white">
                                        <tr v-for="method in getPaymentMethods" :key="method.id">
                                            <td class="px-4 py-3 font-medium text-slate-900">{{ method.name }}</td>
                                            <td class="px-4 py-3 text-right font-semibold" :class="Number(method.fee) > 0 ? 'text-slate-900' : 'text-green-700'">
                                                {{ Number(method.fee) > 0 ? `+ ${formatPrice(method.fee)} €` : 'Zdarma' }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <p v-else class="text-sm text-slate-500">Možnosti úhrady sa zobrazujú priamo v košíku.</p>
                        </section>

                        <section class="rounded-md border border-blue-200 bg-blue-50 p-5 text-blue-950">
                            <h2 class="text-lg font-semibold">Pre obce, mestá, školy a štátne inštitúcie</h2>
                            <p class="mt-2 text-sm leading-6">
                                Obecným úradom, mestám, základným a stredným školám aj verejným inštitúciám
                                dodávame tovar <strong>automaticky na faktúru so splatnosťou 14 dní</strong>.
                                V košíku môžete uviesť priamo <strong>číslo vašej internej objednávky alebo zmluvy</strong>,
                                aby sa prenieslo do evidencie a fakturácie.
                            </p>
                            <div class="mt-4 flex flex-wrap gap-3">
                                <router-link :to="{ name: 'public.index' }" class="rounded-md bg-blue-800 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-900">
                                    Prejsť do katalógu
                                </router-link>
                                <router-link :to="{ name: 'sales.request' }" class="rounded-md border border-blue-800 bg-white px-4 py-2 text-sm font-semibold text-blue-800 hover:bg-blue-50">
                                    Požiadať o cenovú ponuku
                                </router-link>
                            </div>
                        </section>
                    </div>
                </div>
            </section>
        </template>
    </BaseLayout>
</template>
