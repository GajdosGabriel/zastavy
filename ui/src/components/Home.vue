<script setup lang="ts">
import { onMounted, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import usePaginator from '../store/StorePaginator';
import { catalogQuery, changeCatalogQuery } from '../models/catalogQuery';
import BaseLayout from './layout/BaseLayout.vue';
import cart from './checkout/cart.vue';
import nazoryZakaznikov from './pages/nazoryZakaznikov.vue';
import CatalogFilter from './product/CatalogFilter.vue';
import { storeToRefs } from "pinia";
import { useHome } from "../store/StoreHome";
import useQuery from "../store/StoreQuery";
import templateProduct from '../models/templateProduct';
import { setJsonLd, organizationJsonLd, websiteJsonLd, absoluteUrl } from '../models/seo';

const homeStore = useHome();
const { getProducts, loadError, loading } = storeToRefs(homeStore);
const { fetchProducts } = homeStore;

const route=useRoute(), router=useRouter(), paginator=usePaginator();
watch(()=>route.query, query=>{
 const store=useQuery(); store.resetQuery();
 for(const [key,value] of Object.entries(catalogQuery(query))) store.setQuery({key:key+'=',value});
 homeStore.applyFilters();
},{immediate:true});
const page=(value:number)=>router.push({query:changeCatalogQuery(route.query,{page:String(value)})});
const setSort=(value:string)=>router.push({query:changeCatalogQuery(route.query,{sort:value==='default'?'':value})});
onMounted(() => {

      setJsonLd('organization', organizationJsonLd());
      setJsonLd('website', websiteJsonLd());
});

// Zoznam tovaru dáva robotovi odkazy na detaily aj mimo sitemap.
watch(getProducts, (products) => {
      if (!products.length) return;

      setJsonLd('itemList', {
            '@context': 'https://schema.org',
            '@type': 'ItemList',
            name: 'Vlajky a zástavy',
            itemListElement: products.map((product, index) => ({
                  '@type': 'ListItem',
                  position: index + 1,
                  name: product.name,
                  url: absoluteUrl(`/product/${product.id}/show/${product.slug}`),
            })),
      });
});

</script>

<template>

      <BaseLayout>

            <template #main>
                  <section class="col-span-12 bg-slate-100 px-3 pb-8 md:px-6">
                        <h1 class="sr-only">Vlajky a zástavy – predaj vlajok Slovenska, obecných zástav a štátnych symbolov</h1>
                        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-md border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-950">
                              <p>
                                    <strong>Obciam, mestám a školám</strong> dodávame tovar automaticky <strong>na faktúru so splatnosťou 14 dní</strong>.
                                    Vlastná výroba obecných a firemných zástav.
                              </p>
                              <router-link :to="{ name: 'sales.request' }" class="shrink-0 font-semibold text-blue-800 underline hover:text-blue-950">
                                    Cenová ponuka →
                              </router-link>
                        </div>

                        <div class="grid gap-6 lg:grid-cols-12">

                              <div class="lg:col-span-9">
                                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                                          <span class="text-sm text-slate-600">
                                                <template v-if="paginator.meta?.total">Počet produktov: <strong>{{ paginator.meta.total }}</strong></template>
                                          </span>
                                          <label class="flex items-center gap-2 text-sm text-slate-700">
                                                <span>Zoradiť:</span>
                                                <select :value="catalogQuery(route.query).sort ?? 'default'" @change="setSort(($event.target as HTMLSelectElement).value)" class="rounded-sm border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                                                      <option value="default">Odporúčané</option>
                                                      <option value="price_asc">Od najlacnejšieho</option>
                                                      <option value="price_desc">Od najdrahšieho</option>
                                                      <option value="name_asc">Podľa názvu (A–Z)</option>
                                                </select>
                                          </label>
                                    </div>
                                    <div v-if="getProducts.length" class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                                          <cart v-for="card in getProducts" :item="templateProduct(card)"
                                                :key="card.id" />
                                    </div>
                                    <div v-else-if="loadError" role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-16 text-center text-red-800">
                                          <p class="mb-4">Tovar sa nepodarilo načítať. Skontrolujte pripojenie a skúste to znova.</p>
                                          <button type="button" @click="fetchProducts()" class="rounded-md bg-blue-800 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-900">Skúsiť znova</button>
                                    </div>
                                    <div v-else-if="loading" role="status" aria-live="polite" class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                                          <span class="sr-only">Načítavam tovar…</span>
                                          <div v-for="n in 6" :key="n" class="h-72 animate-pulse rounded-md bg-slate-200" aria-hidden="true"></div>
                                    </div>
                                    <p v-else class="rounded-md border border-dashed border-slate-300 bg-white px-4 py-16 text-center text-slate-500">
                                          Zvoleným filtrom nezodpovedá žiadny tovar.
                                    </p>
                                    <nav v-if="paginator.meta && paginator.meta.last_page > 1" aria-label="Stránkovanie katalógu" class="flex justify-center items-center gap-4 mt-6">
                                          <button :disabled="paginator.meta.current_page <= 1" @click="page(paginator.meta.current_page-1)" class="rounded-sm border p-2 disabled:opacity-40">Predchádzajúca</button>
                                          <span>Strana {{paginator.meta.current_page}} z {{paginator.meta.last_page}}</span>
                                          <button :disabled="paginator.meta.current_page >= paginator.meta.last_page" @click="page(paginator.meta.current_page+1)" class="rounded-sm border p-2 disabled:opacity-40">Ďalšia</button>
                                    </nav>
                                    <div class="mt-6 lg:hidden">
                                          <nazoryZakaznikov />
                                    </div>
                              </div>

                              <aside class="order-first space-y-5 lg:order-none lg:col-span-3">
                                    <div class="space-y-5 lg:sticky lg:top-4">
                                          <CatalogFilter />
                                          <div class="hidden lg:block">
                                                <nazoryZakaznikov />
                                          </div>
                                          <div class="hidden rounded-md border border-slate-200 bg-white p-4 shadow-xs lg:block">
                                                <router-link to="/dopyt" class="block font-semibold text-blue-700 underline hover:text-blue-900">Požiadať o cenovú ponuku</router-link>
                                          </div>
                                    </div>
                              </aside>
                        </div>
                  </section>
            </template>

      </BaseLayout>

</template>
