import { defineStore } from "pinia";
import { Page } from "../constants";

const publicMainNavigation: Page[] = [
    {
        NAME: "Cenová ponuka",
        ROUTE: "sales.request",
        URL: "/dopyt",
        ICON: "",
    },
    {
        NAME: "Doprava a platba",
        ROUTE: "public.shippingPayment",
        URL: "/doprava-a-platba",
        ICON: "",
    },
    {
        NAME: "Poradca",
        ROUTE: "public.advisor",
        URL: "/poradca",
        ICON: "",
    },
    {
        NAME: "Kontakt",
        ROUTE: "public.contactUs",
        URL: "/kontakt",
        ICON: "",
    },
];

interface NavigationState {
    main: Page[];
}

export const useNavigation = defineStore("navigation", {
    state: (): NavigationState => ({
        main: [...publicMainNavigation],
    }),

    getters: {
        getMainNavigation: (state): Page[] => state.main,
    },

    actions: {
        setMainNavigation(items?: Page[]): void {
            this.main = items?.length ? items : [...publicMainNavigation];
        },

        resetNavigation(): void {
            this.main = [...publicMainNavigation];
        },
    },
});

export default useNavigation;
