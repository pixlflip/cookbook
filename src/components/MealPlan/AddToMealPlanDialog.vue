<!--
SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors

SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later
-->

<template>
    <NcDialog
        :open="open"
        :name="t('cookbook', 'Add to meal plan')"
        @update:open="$emit('close')"
    >
        <div class="form">
            <p class="recipe-name">{{ recipe?.name }}</p>
            <label>
                {{ t('cookbook', 'Date') }}
                <input v-model="date" type="date" />
            </label>
            <label>
                {{ t('cookbook', 'Slot') }}
                <select v-model="slot">
                    <option v-for="value in slots" :key="value" :value="value">
                        {{ value.charAt(0).toUpperCase() + value.slice(1) }}
                    </option>
                </select>
            </label>
            <label>
                {{ t('cookbook', 'Servings') }}
                <input
                    v-model.number="servings"
                    type="number"
                    min="0"
                    step="0.5"
                />
            </label>
        </div>

        <template #actions>
            <NcButton @click="$emit('close')">
                {{ t('cookbook', 'Cancel') }}
            </NcButton>
            <NcButton type="primary" @click="save">
                {{ t('cookbook', 'Add') }}
            </NcButton>
        </template>
    </NcDialog>
</template>

<script setup>
import { ref, watch } from 'vue';
import NcButton from '@nextcloud/vue/components/NcButton';
import NcDialog from '@nextcloud/vue/components/NcDialog';
import { showError, showSuccess } from '@nextcloud/dialogs';
import api from 'cookbook/js/api-interface';
import { toIsoDate } from 'cookbook/js/mealplan/dateUtils';

const t = window.t;

const props = defineProps({
    open: { type: Boolean, default: false },
    recipe: { type: Object, default: null },
});

const emit = defineEmits(['close']);

const slots = ['breakfast', 'lunch', 'dinner', 'snack'];
const date = ref(toIsoDate(new Date()));
const slot = ref('dinner');
const servings = ref(null);

watch(
    () => props.open,
    (open) => {
        if (!open) {
            return;
        }
        date.value = toIsoDate(new Date());
        slot.value = 'dinner';
        const recipeYield = props.recipe?.recipeYield;
        const parsed = parseInt(
            String(Array.isArray(recipeYield) ? recipeYield[0] : recipeYield),
            10,
        );
        servings.value = parsed > 0 ? parsed : null;
    },
);

async function save() {
    try {
        await api.mealPlan.create({
            date: date.value,
            slot: slot.value,
            recipeId: props.recipe?.id ?? null,
            name: props.recipe?.name ?? '',
            servings: servings.value,
        });
        showSuccess(t('cookbook', 'Added to the meal plan'));
        emit('close');
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not add to the meal plan'),
        );
    }
}
</script>

<style scoped>
.form {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.form label {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.form input,
.form select {
    max-width: 20rem;
    padding: 0.4rem;
}

.recipe-name {
    font-weight: bold;
}
</style>
