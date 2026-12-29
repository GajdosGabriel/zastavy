<script setup>
import BaseLayout from '../layout/BaseLayout.vue';
</script>

<template>
    <BaseLayout>
        <template #main>
            <section class="gdpr-page px-4 pb-10 sm:px-7">
                <div class="gdpr-shell overflow-hidden rounded-md border border-slate-200 bg-white shadow-xs">
                    <div class="bg-blue-900 px-5 py-8 text-white sm:px-8">
                        <p class="text-sm font-semibold uppercase tracking-wide text-blue-100">
                            Zástavy-vlajky.sk
                        </p>
                        <h1 class="mt-2 text-3xl font-semibold sm:text-4xl">
                            Ochrana osobných údajov
                        </h1>
                        <p class="mt-3 max-w-3xl text-base leading-7 text-blue-50">
                            Informácie o spracúvaní osobných údajov v internetovom obchode zastavy-vlajky.sk
                            v súlade s Nariadením (EÚ) 2016/679 (GDPR) a zákonom č. 18/2018 Z. z.
                        </p>
                    </div>

                    <div class="space-y-8 p-5 text-slate-700 leading-7 sm:p-8">
                        <section>
                            <h2 class="mb-3 text-xl font-semibold text-slate-900">1. Prevádzkovateľ osobných údajov</h2>
                            <p>
                                Prevádzkovateľom je <strong>Gajdoš Gabriel – Reprezent</strong>,
                                sídlo: <strong>Sekčovská 19, 086 41 Raslavice</strong>,
                                prevádzka: <strong>Slatinská 14, 821 07 Bratislava</strong>,
                                IČO: <strong>14 287 315</strong>, DIČ: <strong>1020747398</strong>,
                                IČ DPH: <strong>SK1020747398</strong>.
                                Spracúvanie prebieha v súlade s Nariadením Európskeho parlamentu a Rady (EÚ) 2016/679
                                (GDPR) a zákonom č. 18/2018 Z. z. o ochrane osobných údajov.
                            </p>
                            <p class="mt-2">
                                Kontaktovať nás môžete na e-mailovej adrese
                                <a href="mailto:obchod@zastavy-vlajky.sk" class="text-blue-800 hover:underline">obchod@zastavy-vlajky.sk</a>,
                                telefonicky na <a href="tel:+421905320616" class="text-blue-800 hover:underline">0905 320 616</a>
                                alebo prostredníctvom stránky
                                <router-link to="/kontakt" class="text-blue-800 underline underline-offset-4 hover:text-blue-600">Kontakt</router-link>.
                            </p>
                        </section>

                        <section>
                            <h2 class="mb-3 text-xl font-semibold text-slate-900">2. Rozsah, účel, právny základ a doba uchovávania</h2>
                            <div class="space-y-4">
                                <div>
                                    <h3 class="mb-1 font-semibold text-slate-900">Vybavenie objednávok a cenových dopytov (plnenie zmluvy)</h3>
                                    <p>
                                        Spracúvame údaje potrebné na uzatvorenie a plnenie zmluvy: názov organizácie/meno,
                                        kontaktná osoba, fakturačná a doručovacia adresa, e-mail, telefón, IČO/DIČ/IČ DPH,
                                        číslo objednávky odberateľa a prílohy (podklady k výrobe). Právnym základom je
                                        čl. 6 ods. 1 písm. b) GDPR. Údaje uchovávame počas trvania zmluvného vzťahu
                                        a plynutia záručných/reklamačných lehôt.
                                    </p>
                                </div>
                                <div>
                                    <h3 class="mb-1 font-semibold text-slate-900">Účtovníctvo a daňové povinnosti (zákonná povinnosť)</h3>
                                    <p>
                                        Fakturačné údaje a účtovné doklady uchovávame podľa zákona o účtovníctve a daňových
                                        predpisov po dobu <strong>10 rokov</strong> od konca príslušného účtovného obdobia
                                        (čl. 6 ods. 1 písm. c) GDPR).
                                    </p>
                                </div>
                                <div>
                                    <h3 class="mb-1 font-semibold text-slate-900">Komunikácia k objednávke a priamy marketing existujúcim zákazníkom</h3>
                                    <p>
                                        K vybavenej objednávke môžeme zaslať súvisiace oznámenia o stave dodania a s odberateľmi
                                        ponuku podobného tovaru (oprávnený záujem podľa čl. 6 ods. 1 písm. f) GDPR),
                                        najviac po dobu 3 rokov od poslednej objednávky. Proti takémuto zasielaniu môžete
                                        kedykoľvek namietať alebo sa odhlásiť jedným kliknutím v pätičke e-mailu.
                                    </p>
                                </div>
                            </div>
                        </section>

                        <section>
                            <h2 class="mb-3 text-xl font-semibold text-slate-900">3. Cookies a lokálne úložisko prehliadača</h2>
                            <p>
                                Tento web <strong>nepoužíva reklamné ani sledovacie cookies tretích strán</strong>.
                                Používame výlučne nevyhnutné technické úložisko prehliadača potrebné na fungovanie e-shopu:
                            </p>
                            <ul class="mt-2 space-y-1.5 pl-5 list-disc">
                                <li><strong>Obsah košíka a rozpracovaná objednávka</strong> (`localStorage`) – aby sa vybrané položky nestratili pri obnovení stránky.</li>
                                <li><strong>Technická prihlasovacia cookie</strong> (`auth_token`, `HttpOnly`) – iba pre prihlásených používateľov účtu.</li>
                                <li><strong>Video o nás v pätičke</strong> (Vimeo) – prehrávač sa vôbec nenačíta pri návšteve stránky; aktivuje sa až po kliknutí na tlačidlo „Prehrať video“ v režime so zníženým sledovaním (`dnt=1`).</li>
                            </ul>
                        </section>

                        <section>
                            <h2 class="mb-3 text-xl font-semibold text-slate-900">4. Príjemcovia osobných údajov</h2>
                            <p>
                                Osobné údaje poskytujeme iba v nevyhnutnom rozsahu zmluvným partnerom na území EÚ:
                            </p>
                            <ul class="mt-2 space-y-1.5 pl-5 list-disc">
                                <li><strong>Prepravné spoločnosti</strong> (Slovenská pošta, kuriérska služba) – doručenie zásielky.</li>
                                <li><strong>Externé účtovníctvo</strong> – spracovanie daňových a účtovných dokladov.</li>
                                <li><strong>Webhosting a technická prevádzka</strong> (Websupport s.r.o. a technické služby na doručovanie e-mailov).</li>
                            </ul>
                            <p class="mt-2">Osobné údaje nepredávame tretím stranám a nezamýšľame ich prenos do tretích krajín mimo EHP.</p>
                        </section>

                        <section>
                            <h2 class="mb-3 text-xl font-semibold text-slate-900">5. Vaše práva ako dotknutej osoby</h2>
                            <ul class="space-y-2 pl-5 list-disc">
                                <li><strong class="text-slate-900">Právo na prístup</strong> k osobným údajom, ktoré o vás spracúvame.</li>
                                <li><strong class="text-slate-900">Právo na opravu</strong> nepresných alebo neúplných údajov.</li>
                                <li><strong class="text-slate-900">Právo na výmaz</strong> (s výnimkou údajov, ktoré musíme uchovávať zo zákona, napr. účtovné doklady).</li>
                                <li><strong class="text-slate-900">Právo na obmedzenie spracúvania</strong> a <strong class="text-slate-900">právo namietať</strong> voči spracúvaniu na základe oprávneného záujmu.</li>
                                <li><strong class="text-slate-900">Právo na prenositeľnosť</strong> údajov v štruktúrovanom, strojovo čitateľnom formáte.</li>
                                <li><strong class="text-slate-900">Právo podať sťažnosť</strong> dozornému orgánu: Úrad na ochranu osobných údajov SR, Hraničná 12, 820 07 Bratislava 27 (<a href="https://dataprotection.gov.sk" target="_blank" rel="noopener noreferrer" class="text-blue-800 hover:underline">dataprotection.gov.sk</a>).</li>
                            </ul>
                            <p class="mt-4 text-sm text-slate-500">
                                Tieto zásady sú účinné od 1. 1. 2027.
                            </p>
                        </section>
                    </div>
                </div>
            </section>
        </template>
    </BaseLayout>
</template>

<style scoped>
.gdpr-page {
    grid-column: 1 / -1;
    width: 100%;
    min-width: 0;
}

.gdpr-shell {
    width: 100%;
}
</style>
