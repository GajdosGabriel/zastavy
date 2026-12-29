import { createRouter, createWebHistory } from 'vue-router';
import product from './product';
import order from './order';
import customer from './customer';
import stock from './stock';
import user from './user';
import announcement from './announcement';
import admin from './admin';
import useStoreErrors from '../store/StoreErrors';
import useStoreOrders from '../store/StoreOrders';
import useUser from '../store/StoreUsers';
import { hasSessionHint } from '../authSession';
import { applyRouteSeo, DEFAULT_TITLE, DEFAULT_DESCRIPTION } from '../models/seo';



const routes = [
    {path:'/dopyt',name:'sales.request',component:()=>import('../components/sales/QuoteRequest.vue'),meta:{title:'Cenová ponuka'}},
    {path:'/ponuka/:uuid',name:'sales.quote.public',component:()=>import('../components/sales/QuoteView.vue'),meta:{title:'Cenová ponuka'}},
    {path:'/predaj',name:'sales.index',component:()=>import('../components/sales/SalesDashboard.vue'),meta:{title:'Ponuky a výroba',requiresAuth:true}},
    {path:'/predaj/ponuky',name:'sales.quotes.index',component:()=>import('../components/sales/QuoteIndex.vue'),meta:{title:'Cenové ponuky',requiresAuth:true}},
    {path:'/predaj/ponuky/nova',name:'sales.quote.create',component:()=>import('../components/sales/QuoteEditor.vue'),meta:{title:'Nová cenová ponuka',requiresAuth:true}},
    {path:'/predaj/ponuky/:id(\\d+)',name:'sales.quote',component:()=>import('../components/sales/QuoteEditor.vue'),meta:{title:'Cenová ponuka',requiresAuth:true}},
    {path:'/predaj/sablony',name:'sales.templates',component:()=>import('../components/sales/MessageTemplateIndex.vue'),meta:{title:'Šablóny správ',requiresAuth:true}},
    {path:'/vyroba/:orderId',name:'production.show',component:()=>import('../components/sales/ProductionView.vue'),meta:{title:'Komunikácia so zákazníkom',requiresAuth:true}},
    {path:'/grafika/:uuid',name:'artwork.public',component:()=>import('../components/sales/ProductionView.vue'),meta:{title:'Schválenie grafiky'}},
    // Odkaz z e-mailov objednávky; /grafika/:uuid ostáva pre už rozoslané odkazy.
    {path:'/objednavka/:uuid/spravy',name:'order.messages.public',component:()=>import('../components/sales/ProductionView.vue'),meta:{title:'Správy k objednávke'}},
    ...product,
    ...order,
    ...customer,
    ...stock,
    ...user,
    ...announcement,
    ...admin,
    {
        path: '/',
        name: 'public.index',
        components: {
            default: () => import('../components/Home.vue'),
            // navigation: () => import('../components/pages/navigationMain.vue')
        },
        meta: {
            title: DEFAULT_TITLE,
            description: DEFAULT_DESCRIPTION,
        }
    },
    {
        path: '/dashboard',
        name: 'dashboard.index',
        components: {
            default: () => import('../components/pages/dashboard.vue'),
        },
        meta: {
            title: 'Dashboard',
            requiresAuth: true,
        }
    },
    {
        // Bývalá duplicitná kópia dashboardu — staré odkazy presmerujeme.
        path: '/admin',
        name: 'admin.index',
        redirect: { name: 'dashboard.index' },
    },
    {
        path: '/product/:productId/show/:productSlug',
        name: 'public.products.show',
        components: {
            default: () => import('../components/product/PublicProductShow.vue'),
        },
        // Titulok, popis aj structured data doplní komponent po načítaní produktu.
        meta: {
            title: 'Detail produktu',
        }
    },
    {
        path: '/obchodne-podmienky',
        name: 'public.obchodne.podmienky',
        components: {
            default: () => import('../components/pages/obchodnePodmienky.vue'),
        },
        meta: {
            title: 'Obchodné podmienky',
            description: 'Obchodné podmienky nákupu vlajok a zástav — objednávka, dodanie, platba, '
                + 'reklamácie a odstúpenie od zmluvy.',
        }
    },
    {
        path: '/ochrana-osobnych-udajov',
        name: 'public.ochranaOsobnychUdajov',
        components: {
            default: () => import('../components/pages/ochranaOsobnychUdajov.vue'),
        },
        meta: {
            title: 'Ochrana osobných údajov',
            description: 'Aké osobné údaje spracúvame pri objednávke, na aký účel a ako dlho, '
                + 'a aké práva máte podľa GDPR.',
        }
    },
    {
        path: '/doprava-a-platba',
        name: 'public.shippingPayment',
        components: {
            default: () => import('../components/pages/DopravaPlatba.vue'),
        },
        meta: {
            title: 'Doprava a platba',
            description: 'Prehľad cien dopravy, dopravy zdarma a možností platby vrátane faktúry so splatnosťou 14 dní pre obce a školy.',
        }
    },
    {
        path: '/poradca',
        name: 'public.advisor',
        components: {
            default: () => import('../components/pages/PoradcaVyberom.vue'),
        },
        meta: {
            title: 'Poradca výberom – vlajka vs. zástava',
            description: 'Aký je rozdiel medzi vlajkou a zástavou a aký rozmer zvoliť podľa výšky stožiara.',
        }
    },
    {
        path: '/kontakt',
        name: 'public.contactUs',
        components: {
            default: () => import('../components/pages/contactUs.vue'),
        },
        meta: {
            title: 'Kontakt',
            description: 'Kontakt na predajcu vlajok a zástav: obchod@zastavy-vlajky.sk, '
                + 'tel. 0905 320 616. Poradíme obciam, školám aj firmám s výberom.',
        }
    },

    {
        path: '/kosik',
        name: 'public.cart.index',
        components: {
            default: () => import('../components/checkout/CartIndex.vue'),
        },
        meta: {
            title: 'Nákupný košík'
        }
    },

    {
        path: '/objednavka-odoslana',
        name: 'public.thankYouForOrder.show',
        components: {
            default: () => import('../components/layout/thankYouForOrder.vue'),
        },
        meta: {
            title: 'Objednávka odoslaná'
        }
    },

    {
        path: '/objednavka/:uuid',
        name: 'public.order.show',
        components: {
            default: () => import('../components/pages/PublicOrderView.vue'),
        },
        meta: {
            title: 'Detail objednávky'
        }
    },

    {
        // Odkaz z potvrdzovacieho e-mailu; prístup stráži ?token=, nie prihlásenie.
        path: '/objednavka/:uuid/adresa',
        name: 'public.order.deliveryAddress',
        components: {
            default: () => import('../components/pages/PublicDeliveryAddressEdit.vue'),
        },
        meta: {
            title: 'Zmena adresy doručenia'
        }
    },

    {
        path: '/login',
        name: 'public.login.index',
        components: {
            default: () => import('../components/auth/loginIndex.vue'),
        },
        meta: {
            title: 'Prihlásenie',
            guestOnly: true,
        }
    },

    // Registrácia zatiaľ nie je pripravená — backend ju odmieta (REGISTRATION_ENABLED).
    {
        path: '/register',
        name: 'public.register.index',
        redirect: { name: 'public.login.index' },
    },

    {
        path: '/forgot-password',
        name: 'public.forgotPassword',
        components: {
            default: () => import('../components/auth/ForgotPassword.vue'),
        },
        meta: {
            title: 'Zabudnuté heslo',
            guestOnly: true,
        }
    },

    {
        path: '/reset-password',
        name: 'public.resetPassword',
        components: {
            default: () => import('../components/auth/ResetPassword.vue'),
        },
        meta: {
            title: 'Nastaviť nové heslo',
            guestOnly: true,
        }
    },


    {
        path: '/:pathMatch(.*)*', name: 'Stranka-sa-nenasla',
        component: () => import('../components/pages/notFound.vue'),
        meta: {
            title: 'Stránka sa nenašla'
        }
    }
]


const router = createRouter({
    history: createWebHistory(),
    linkActiveClass: "nav_link_active",
    routes,
    // linkActiveClass: 'active',
    scrollBehavior(to, from, savedPosition) {
        // always scroll to top
        return { top: 0, behavior: 'smooth' }
    }
})

// Guard vracia cieľ presmerovania; bez návratovej hodnoty navigácia pokračuje.
router.beforeResolve(async (to) => {
    useStoreErrors().resetErrors();
    useStoreOrders().resetOrder();

    // Pinia store — hodnoty cez store (getUser je getter, bez .value).
    const usersStore = useUser();

    if (hasSessionHint() && !usersStore.getUser?.isAuth) {
        await usersStore.fetchUser();
    }

    if (to.meta.guestOnly && usersStore.getUser?.isAuth) {
        return { name: 'dashboard.index' };
    }

    if (to.meta.requiresAuth && !usersStore.getUser?.isAuth) {
        return { name: 'public.login.index' };
    }

    if (to.meta.superAdminOnly && !usersStore.getUser?.roles?.some((role) => ['super-admin', 'admin'].includes(role))) {
        return {
            name: usersStore.getUser?.isAuth ? 'dashboard.index' : 'public.login.index'
        };
    }
})

// Titulok, popis, canonical, OG a structured data — <head> sa inak medzi routami nemení.
router.afterEach((to) => {
    applyRouteSeo(to);
})


export default router;
