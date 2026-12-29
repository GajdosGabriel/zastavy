<script setup>
import { nextTick, ref, watch } from 'vue';
import { storeToRefs } from 'pinia';
import ErrorPanel from './ErrorPanel.vue';
import useErrors from '../../store/StoreErrors';

const { getErrors } = storeToRefs(useErrors());
const errorPanelRef = ref(null);

watch(
    () => getErrors.value.length,
    async (count) => {
        if (!count) {
            return;
        }

        await nextTick();
        // Ak je už označené konkrétne chybné pole formulára, nescrollujeme ho preč.
        if (document.querySelector('main [aria-invalid="true"]')) {
            return;
        }
        errorPanelRef.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
);
</script>

<template>
    <div v-if="getErrors.length > 0" ref="errorPanelRef" class="col-span-12 px-3 pt-3 scroll-mt-4">
        <ErrorPanel />
    </div>
</template>
