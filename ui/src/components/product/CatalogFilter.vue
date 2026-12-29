<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAttributes } from '../../store/StoreAttributes';
import axios from '../../axiosInstance';
import { catalogQuery, changeCatalogQuery } from '../../models/catalogQuery';

const route = useRoute();
const router = useRouter();
const attributes = useAttributes();
const categories = ref([]);
const search = ref('');
const from = ref('');
const to = ref('');
const priceError = ref('');

const query = computed(() => catalogQuery(route.query));
watch(query, (q) => {
    search.value = q.bySearchInput ?? '';
    from.value = q.priceFrom ?? '';
    to.value = q.priceTo ?? '';
    priceError.value = '';
}, { immediate: true });

onMounted(async () => {
    attributes.fetchFacets().catch(() => {});
    try {
        categories.value = (await axios.get('/catalog-categories')).data;
    } catch {
        categories.value = [];
    }
});

const change = (patch) => router.push({ query: changeCatalogQuery(route.query, patch) });
const selected = computed(() => Object.fromEntries((query.value.byAttribute ?? '').split(',').filter(Boolean).map((group) => {
    const [key, value = ''] = group.split(':');
    return [key, value.split('|')];
})));

function toggle(code, value) {
    const next = { ...selected.value };
    const values = next[code] ?? [];
    next[code] = values.includes(value) ? values.filter((v) => v !== value) : [...values, value];
    change({ byAttribute: Object.entries(next).filter(([, v]) => v.length).map(([k, v]) => k + ':' + v.join('|')).join(',') });
}

function applyPrice() {
    const min = String(from.value ?? '').trim();
    const max = String(to.value ?? '').trim();
    if (min !== '' && max !== '' && Number(min) > Number(max)) {
        priceError.value = 'Cena „Od“ nesmie byť väčšia ako „Do“.';
        return;
    }
    priceError.value = '';
    change({ priceFrom: min, priceTo: max });
}
</script>

<template>
    <div class="space-y-4 rounded-md border border-slate-200 bg-white p-4 shadow-xs">
        <form @submit.prevent="change({ bySearchInput: search })" class="space-y-2">
            <label for="catalog-search" class="block text-sm font-semibold text-slate-900">Hľadať tovar</label>
            <div class="flex gap-2">
                <input id="catalog-search" v-model="search" type="search" maxlength="200" placeholder="Názov alebo kód…" class="min-w-0 flex-1 rounded-sm border border-slate-300 px-2.5 py-1.5 text-sm" />
                <button class="rounded-sm bg-blue-700 px-3 py-1.5 text-sm font-semibold text-white hover:bg-blue-800">Hľadať</button>
            </div>
        </form>

        <label v-if="categories.length" class="block text-sm font-medium text-slate-800">
            Kategória
            <select :value="query.byCategory ?? ''" @change="change({ byCategory: $event.target.value })" class="mt-1 block w-full rounded-sm border border-slate-300 bg-white p-2 text-sm">
                <option value="">Všetky kategórie</option>
                <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
        </label>

        <details open class="border-t border-slate-100 pt-3">
            <summary class="cursor-pointer text-sm font-semibold text-slate-900">Filtre</summary>
            <fieldset v-for="facet in attributes.getFacets" :key="facet.code" class="mt-3">
                <legend class="text-sm font-medium text-slate-800">{{ facet.name }}</legend>
                <label v-for="value in facet.values" :key="value.id" class="flex items-center gap-2 py-1 text-sm text-slate-700">
                    <input type="checkbox" :checked="(selected[facet.code] ?? []).includes(value.code)" @change="toggle(facet.code, value.code)" />
                    {{ value.value }}
                </label>
            </fieldset>

            <label class="my-3 flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="inStock" aria-label="Len skladom" :checked="query.inStock === '1'" @change="change({ inStock: $event.target.checked ? '1' : '' })" />
                Len skladom
            </label>

            <form @submit.prevent="applyPrice" class="space-y-2">
                <p class="text-sm font-medium text-slate-800">Cena s DPH (€)</p>
                <div class="flex gap-2">
                    <input v-model="from" aria-label="Cena od" placeholder="Od" type="number" min="0" step="0.01" class="w-1/2 rounded-sm border border-slate-300 p-2 text-sm" />
                    <input v-model="to" aria-label="Cena do" placeholder="Do" type="number" min="0" step="0.01" class="w-1/2 rounded-sm border border-slate-300 p-2 text-sm" />
                </div>
                <p v-if="priceError" class="text-xs font-semibold text-red-600">{{ priceError }}</p>
                <button type="submit" class="rounded-md border border-blue-800 bg-blue-800 px-3 py-1.5 text-sm font-semibold text-white hover:bg-blue-900">Použiť cenu</button>
            </form>
        </details>

        <button v-if="Object.keys(query).length" type="button" @click="router.push({ query: {} })" class="text-sm font-medium text-red-700 hover:underline">
            Zrušiť filtre
        </button>
    </div>
</template>
