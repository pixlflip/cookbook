<!--
SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors

SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later
-->

<template>
    <NcDialog
        :open="open"
        :name="
            entry
                ? t('cookbook', 'Edit meal plan entry')
                : t('cookbook', 'Add to meal plan')
        "
        @update:open="$emit('close')"
    >
        <div class="entry-form">
            <label>
                {{ t('cookbook', 'Date') }}
                <input v-model="form.date" type="date" />
            </label>

            <label>
                {{ t('cookbook', 'Slot') }}
                <select v-model="form.slot">
                    <option v-for="slot in slots" :key="slot" :value="slot">
                        {{ slotLabel(slot) }}
                    </option>
                </select>
            </label>

            <fieldset class="mode">
                <label>
                    <input v-model="mode" type="radio" value="recipe" />
                    {{ t('cookbook', 'Recipe') }}
                </label>
                <label>
                    <input v-model="mode" type="radio" value="text" />
                    {{ t('cookbook', 'Free text') }}
                </label>
            </fieldset>

            <template v-if="mode === 'recipe'">
                <label class="search">
                    {{ t('cookbook', 'Search recipe') }}
                    <input
                        v-model="search"
                        type="text"
                        :placeholder="t('cookbook', 'Type to search …')"
                    />
                </label>
                <ul v-if="filteredRecipes.length" class="recipe-results">
                    <li
                        v-for="recipe in filteredRecipes"
                        :key="recipe.recipe_id"
                    >
                        <button
                            type="button"
                            :class="{
                                selected: form.recipeId === recipe.recipe_id,
                            }"
                            @click="selectRecipe(recipe)"
                        >
                            {{ recipe.name }}
                        </button>
                    </li>
                </ul>
                <p v-if="form.recipeId" class="selected-recipe">
                    {{ t('cookbook', 'Selected') }}:
                    <strong>{{ form.name }}</strong>
                </p>
            </template>

            <label v-else>
                {{ t('cookbook', 'Item') }}
                <input
                    v-model="form.name"
                    type="text"
                    :placeholder="t('cookbook', 'e.g. Leftovers')"
                />
            </label>

            <label>
                {{ t('cookbook', 'Servings') }}
                <input
                    v-model.number="form.servings"
                    type="number"
                    min="0"
                    step="0.5"
                />
            </label>
        </div>

        <template #actions>
            <NcButton v-if="entry" type="error" @click="remove">
                {{ t('cookbook', 'Delete') }}
            </NcButton>
            <NcButton @click="$emit('close')">
                {{ t('cookbook', 'Cancel') }}
            </NcButton>
            <NcButton type="primary" :disabled="saving" @click="save">
                {{ t('cookbook', 'Save') }}
            </NcButton>
        </template>
    </NcDialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import NcButton from '@nextcloud/vue/components/NcButton';
import NcDialog from '@nextcloud/vue/components/NcDialog';
import { showError } from '@nextcloud/dialogs';
import api from 'cookbook/js/api-interface';

const t = window.t;

const props = defineProps({
    open: { type: Boolean, default: false },
    entry: { type: Object, default: null },
    defaultDate: { type: String, default: '' },
    defaultSlot: { type: String, default: 'dinner' },
    recipes: { type: Array, default: () => [] },
    slots: {
        type: Array,
        default: () => ['breakfast', 'lunch', 'dinner', 'snack'],
    },
});

const emit = defineEmits(['close', 'saved']);

const mode = ref('recipe');
const search = ref('');
const saving = ref(false);
const form = ref({
    date: props.defaultDate,
    slot: props.defaultSlot,
    recipeId: null,
    name: '',
    servings: null,
});

watch(
    () => [props.open, props.entry, props.defaultDate, props.defaultSlot],
    () => {
        if (!props.open) {
            return;
        }

        const entry = props.entry;
        form.value = {
            date: entry?.date ?? props.defaultDate,
            slot: entry?.slot ?? props.defaultSlot,
            recipeId: entry?.recipeId ?? null,
            name: entry?.name ?? '',
            servings: entry?.servings ?? null,
        };
        mode.value = entry?.recipeId ? 'recipe' : entry ? 'text' : 'recipe';
        search.value = '';
    },
    { immediate: true },
);

const filteredRecipes = computed(() => {
    const query = search.value.trim().toLowerCase();
    const recipes = props.recipes.filter(
        (recipe) => !query || recipe.name.toLowerCase().includes(query),
    );
    return recipes.slice(0, 25);
});

function slotLabel(slot) {
    return slot.charAt(0).toUpperCase() + slot.slice(1);
}

async function selectRecipe(recipe) {
    form.value.recipeId = recipe.recipe_id;
    form.value.name = recipe.name;

    try {
        const response = await api.recipes.get(recipe.recipe_id);
        const recipeYield = response.data?.recipeYield;
        const parsed = parseInt(
            String(Array.isArray(recipeYield) ? recipeYield[0] : recipeYield),
            10,
        );
        if (!form.value.servings && parsed > 0) {
            form.value.servings = parsed;
        }
    } catch {
        // The recipe yield is only a convenience default.
    }
}

async function save() {
    const payload = {
        date: form.value.date,
        slot: form.value.slot,
        servings: form.value.servings,
    };

    if (mode.value === 'recipe') {
        if (!form.value.recipeId) {
            showError(t('cookbook', 'Please select a recipe'));
            return;
        }
        payload.recipeId = form.value.recipeId;
        payload.name = form.value.name;
    } else {
        payload.recipeId = null;
        payload.name = form.value.name;
        if (!payload.name) {
            showError(t('cookbook', 'Please enter a name'));
            return;
        }
    }

    saving.value = true;
    try {
        if (props.entry) {
            await api.mealPlan.update(props.entry.id, payload);
        } else {
            await api.mealPlan.create(payload);
        }
        emit('saved');
        emit('close');
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not save the entry'),
        );
    } finally {
        saving.value = false;
    }
}

async function remove() {
    saving.value = true;
    try {
        await api.mealPlan.delete(props.entry.id);
        emit('saved');
        emit('close');
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not delete the entry'),
        );
    } finally {
        saving.value = false;
    }
}
</script>

<style scoped>
.entry-form {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.entry-form label {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.entry-form input,
.entry-form select {
    max-width: 30rem;
    padding: 0.4rem;
}

.mode {
    flex-direction: row;
    gap: 1rem;
}

.mode label {
    flex-direction: row;
    align-items: center;
    gap: 0.25rem;
}

.recipe-results {
    max-height: 15rem;
    padding: 0;
    border: 1px solid var(--color-border);
    border-radius: var(--border-radius);
    margin: 0;
    list-style: none;
    overflow-y: auto;
}

.recipe-results button {
    width: 100%;
    padding: 0.5rem;
    border: none;
    background: none;
    cursor: pointer;
    text-align: start;
}

.recipe-results button:hover,
.recipe-results button.selected {
    background: var(--color-background-hover);
}
</style>
