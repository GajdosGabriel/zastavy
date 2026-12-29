<script setup lang="ts">
import { ref, onMounted, onBeforeUnmount } from "vue";
import { useRoute, useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import { useUsers as useUser } from "../../store/StoreUsers";
import useCheckouts from "../../store/StoreCheckouts";
import useCustomer from "../../store/StoreCustomers";
import { useProducts as useProduct } from "../../store/StoreProducts";
import { useStocks as useStock } from "../../store/StoreStocks";
import { useAnnouncements as useAnnouncement } from "../../store/StoreAnnouncements";
import useNavigation from "../../store/StoreNavigation";
import { hasSessionHint } from "../../authSession";
import mainNavigationDropdown from "./navigationMainDropdown.vue";
import NavKosikLink from "../checkout/NavKosikLink.vue";
import NotificationBell from "./NotificationBell.vue";
import badge from "../plugins/badge.vue";
import { APP_NAME, Page } from "../../constants";
import useOrder from "../../store/StoreOrders";

const mobileMenuOpen = ref(false);
// Admin menu potrebuje ~1050 px; pod touto šírkou ostáva hamburger, inak stránka horizontálne presahuje.
const desktopQuery = window.matchMedia("(min-width: 1100px)");
const isDesktop = ref(desktopQuery.matches);
const syncDesktop = (e: MediaQueryListEvent) => { isDesktop.value = e.matches; };
const route = useRoute();
const router = useRouter();

const isNavActive = (page: Page): boolean => {
    try {
        const resolved = router.resolve({ name: page.ROUTE });
        return route.path.startsWith(resolved.path) && resolved.path !== '/';
    } catch {
        return false;
    }
};

const onClickItem = (item: Page) => {
      mobileMenuOpen.value = false;
      switch (item.ROUTE) {
            case 'dashboard.index': break;
            case 'orders.index': useOrder().resetUrl(); break;
            case 'customers.index': useCustomer().setPaginator(item.URL); break;
            case 'products.index': useProduct().setPaginator(item.URL); break;
            case 'stocks.index': useStock().setPaginator(item.URL); break;
            case 'announcements.index': useAnnouncement().setPaginator(item.URL); break;
            case 'public.contactUs':
            case 'public.obchodne.podmienky':
            case 'public.ochranaOsobnychUdajov':
            case 'public.shippingPayment':
            case 'public.advisor':
            case 'sales.request':
            case 'sales.index':
            case 'sales.quotes.index': break;
            default: break;
      }
};

const { getlocalStorage } = useCheckouts();
const usersStore = useUser();
const { getUser } = storeToRefs(usersStore);
const { fetchUser } = usersStore;
const { getMainNavigation } = storeToRefs(useNavigation());

onMounted(() => {
      desktopQuery.addEventListener("change", syncDesktop);
      if (hasSessionHint() && !getUser.value?.isAuth) {
            fetchUser();
      }
      getlocalStorage();
});

onBeforeUnmount(() => {
      desktopQuery.removeEventListener("change", syncDesktop);
});
</script>

<template>
      <nav class="bg-gray-300 border-b border-gray-100">
            <div class="max-w-7xl mx-auto px-4 sm:px-7">
                  <div class="flex justify-between h-16">
                        <div class="flex">
                              <div class="shrink-0 flex items-center">
                                    <router-link :to="{ name: 'public.index' }"
                                          class="nav_link_active router-link-exact-active nav_link bg-blue-900 rounded-md">
                                          <span class="text-gray-200 font-semibold p-2">
                                                {{ APP_NAME }}
                                          </span>
                                    </router-link>
                              </div>

                              <ul v-if="isDesktop" class="space-x-8 sm:-my-px sm:ml-10 flex">
                                    <li v-for="page in getMainNavigation" :key="page.ROUTE" class="nav_link">
                                          <router-link :to="{ name: page.ROUTE }" @click="onClickItem(page)"
                                                class="nav_link" :class="{ nav_link_active: isNavActive(page) }">
                                                {{ page.NAME }}
                                                <badge v-if="getUser?.order?.isConfirmed && page.ICON === 'badge'"
                                                      :kosik="{ value: getUser.order.isConfirmed, title: 'Počet položiek', class: null }"
                                                      class="ml-1" />
                                          </router-link>
                                    </li>
                              </ul>
                        </div>

                        <div class="flex items-center gap-1 sm:ml-6">
                              <NotificationBell />

                              <main-navigation-dropdown />

                              <NavKosikLink />

                              <!-- Hamburger – only mobile -->
                              <button
                                    type="button"
                                    v-if="!isDesktop"
                                    class="ml-1 rounded-md p-2 text-gray-600 hover:bg-gray-200 hover:text-gray-900 focus:outline-hidden"
                                    @click="mobileMenuOpen = !mobileMenuOpen"
                                    aria-label="Menu"
                                    :aria-expanded="mobileMenuOpen"
                              >
                                    <svg v-if="!mobileMenuOpen" xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                          <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                                    </svg>
                                    <svg v-else xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                          <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                              </button>
                        </div>
                  </div>
            </div>

            <!-- Mobile menu panel -->
            <div v-if="!isDesktop && mobileMenuOpen" class="border-t border-gray-400 bg-gray-200">
                  <ul class="px-4 py-2 space-y-1">
                        <li v-for="page in getMainNavigation" :key="page.ROUTE">
                              <router-link
                                    :to="{ name: page.ROUTE }"
                                    @click="onClickItem(page)"
                                    class="flex items-center rounded-md px-3 py-2 text-sm font-medium text-gray-800 hover:bg-gray-300"
                                    :class="{ 'font-bold text-blue-900': isNavActive(page) }"
                              >
                                    {{ page.NAME }}
                                    <badge v-if="getUser?.order?.isConfirmed && page.ICON === 'badge'"
                                          :kosik="{ value: getUser.order.isConfirmed, title: 'Počet položiek', class: null }"
                                          class="ml-1" />
                              </router-link>
                        </li>
                  </ul>
            </div>
      </nav>
</template>
