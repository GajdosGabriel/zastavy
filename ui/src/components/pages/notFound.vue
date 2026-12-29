<script setup lang="ts">
import BaseLayout from '../layout/BaseLayout.vue';
</script>

<template>
    <BaseLayout>
        <template #main>
            <section class="col-span-12 px-4 py-16 sm:px-7">
                <div class="mx-auto max-w-xl rounded-xl border border-slate-200 bg-white p-8 text-center shadow-xs">
                    <p class="text-sm font-semibold uppercase tracking-wide text-blue-800">Chyba 404</p>
                    <h1 class="mt-2 text-2xl font-semibold text-slate-900">Stránka sa nenašla</h1>
                    <p class="mt-2 text-slate-600">Stránka, ktorú hľadáte, neexistuje alebo bola presunutá.</p>
                    <div class="mt-6 flex flex-wrap justify-center gap-3">
                        <router-link :to="{ name: 'public.index' }" class="rounded-md bg-blue-800 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-900">
                            Prejsť do katalógu
                        </router-link>
                        <router-link :to="{ name: 'sales.request' }" class="rounded-md border border-slate-300 px-5 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                            Požiadať o cenovú ponuku
                        </router-link>
                    </div>
                </div>
            </section>
        </template>
    </BaseLayout>
</template>
