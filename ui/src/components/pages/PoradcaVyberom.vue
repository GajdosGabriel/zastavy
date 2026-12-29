<script setup lang="ts">
import BaseLayout from '../layout/BaseLayout.vue';
import vlajkaPouzitie from '../../assets/images/vlajka_pouzitie.jpg';
import zastavaPouzitie from '../../assets/images/zastava_pouzitie.jpg';
import sadaSymbolov from '../../assets/images/sada_symbolov.jpg';
import statnyZnak from '../../assets/images/statny_znak_na_stenu.jpg';
</script>

<template>
    <BaseLayout>
        <template #main>
            <section class="col-span-12 px-4 pb-10 sm:px-7">
                <div class="overflow-hidden rounded-md border border-slate-200 bg-white shadow-xs">
                    <div class="bg-blue-900 px-5 py-8 text-white sm:px-8">
                        <p class="text-sm font-semibold uppercase tracking-wide text-blue-100">Poradca výberom</p>
                        <h1 class="mt-2 text-3xl font-semibold sm:text-4xl">Vlajka alebo zástava? Aký rozmer vybrať?</h1>
                        <p class="mt-3 max-w-3xl text-base leading-7 text-blue-50">
                            Krátky praktický sprievodca pre obce, školy a firmy, aby ste vybrali správne uchytenie
                            aj rozmer na prvýkrát.
                        </p>
                    </div>

                    <div class="space-y-8 p-5 text-slate-700 leading-7 sm:p-8">
                        <section class="grid gap-6 md:grid-cols-2">
                            <article class="overflow-hidden rounded-md border border-slate-200 bg-slate-50">
                                <img :src="vlajkaPouzitie" alt="Použitie vlajky na stožiar s karabínkami" class="h-52 w-full object-cover" loading="lazy" />
                                <div class="p-5">
                                    <h2 class="text-xl font-semibold text-slate-900">Vlajka (na stožiar s lankom)</h2>
                                    <p class="mt-2 text-sm">
                                        Upevňuje sa na stožiar pomocou <strong>lanka a karabínok</strong>.
                                        Vyťahuje sa a sťahuje priamo na stožiari. Je vhodná na dlhodobé exteriérové
                                        vyvesenie pred obecnými úradmi, školami či firmami.
                                    </p>
                                </div>
                            </article>

                            <article class="overflow-hidden rounded-md border border-slate-200 bg-slate-50">
                                <img :src="zastavaPouzitie" alt="Použitie zástavy s tunelom na žrď" class="h-52 w-full object-cover" loading="lazy" />
                                <div class="p-5">
                                    <h2 class="text-xl font-semibold text-slate-900">Zástava (na žrď s tunelom)</h2>
                                    <p class="mt-2 text-sm">
                                        Má po kratšej strane ušitý <strong>tunel (rukáv)</strong>, do ktorého sa zasúva
                                        drevená alebo hliníková žrď. Používa sa na fasádne držiaky na budovách,
                                        v interiéroch na stojanoch a pri slávnostných príležitostiach.
                                    </p>
                                </div>
                            </article>
                        </section>

                        <section>
                            <h2 class="mb-3 text-xl font-semibold text-slate-900">Odporúčané rozmery vlajky podľa výšky stožiara</h2>
                            <div class="overflow-x-auto rounded-md border border-slate-200">
                                <table class="min-w-full divide-y divide-slate-200 text-sm">
                                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600">
                                        <tr>
                                            <th class="px-4 py-3 text-left">Typ / výška stožiara</th>
                                            <th class="px-4 py-3 text-left">Odporúčaný rozmer vlajky</th>
                                            <th class="px-4 py-3 text-left">Typické použitie</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 bg-white">
                                        <tr>
                                            <td class="px-4 py-3 font-medium text-slate-900">Fasádna žrď (2 – 2,5 m)</td>
                                            <td class="px-4 py-3">100 × 150 cm (zástava s tunelom)</td>
                                            <td class="px-4 py-3">Priečelie školy, obecného úradu, budovy</td>
                                        </tr>
                                        <tr>
                                            <td class="px-4 py-3 font-medium text-slate-900">Stožiar 6 m</td>
                                            <td class="px-4 py-3">100 × 150 cm</td>
                                            <td class="px-4 py-3">Menšie areály, dvory, predzáhradky</td>
                                        </tr>
                                        <tr>
                                            <td class="px-4 py-3 font-medium text-slate-900">Stožiar 8 m</td>
                                            <td class="px-4 py-3">120 × 180 cm alebo 150 × 225 cm</td>
                                            <td class="px-4 py-3">Obecné úrady, školy, sídla firiem</td>
                                        </tr>
                                        <tr>
                                            <td class="px-4 py-3 font-medium text-slate-900">Stožiar 10 – 12 m</td>
                                            <td class="px-4 py-3">150 × 225 cm alebo 200 × 300 cm</td>
                                            <td class="px-4 py-3">Námestia, štátne inštitúcie, veľké objekty</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </section>

                        <section class="grid gap-6 md:grid-cols-2">
                            <div class="flex gap-4 rounded-md border border-slate-200 p-4">
                                <img :src="sadaSymbolov" alt="Sada štátnych symbolov" class="h-24 w-24 shrink-0 rounded-sm object-cover" loading="lazy" />
                                <div>
                                    <h3 class="font-semibold text-slate-900">Štátne symboly do tried a kancelárií</h3>
                                    <p class="mt-1 text-sm">Štátny znak, vlajka, preambula a hymna patria do každej učebne a zasadacej miestnosti verejnej inštitúcie.</p>
                                </div>
                            </div>
                            <div class="flex gap-4 rounded-md border border-slate-200 p-4">
                                <img :src="statnyZnak" alt="Štátny znak na stenu" class="h-24 w-24 shrink-0 rounded-sm object-cover" loading="lazy" />
                                <div>
                                    <h3 class="font-semibold text-slate-900">Výroba obecných a firemných zástav</h3>
                                    <p class="mt-1 text-sm">Vlastný erb alebo logo nám stačí poslať v dopyte – pripravíme nezáväznú cenovú ponuku a grafický náhľad.</p>
                                </div>
                            </div>
                        </section>

                        <div class="flex flex-wrap gap-3 border-t border-slate-200 pt-5">
                            <router-link :to="{ name: 'public.index' }" class="rounded-md bg-blue-800 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-900">
                                Prezrieť katalóg
                            </router-link>
                            <router-link :to="{ name: 'sales.request' }" class="rounded-md border border-blue-800 bg-white px-5 py-2.5 text-sm font-semibold text-blue-800 hover:bg-blue-50">
                                Požiadať o cenovú ponuku
                            </router-link>
                        </div>
                    </div>
                </div>
            </section>
        </template>
    </BaseLayout>
</template>
