<!--
SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors

SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later
-->

<template>
    <div v-if="loading" class="loading">
        <LoadingIndicator :size="40" :delay="300" />
    </div>

    <div v-else-if="list" class="shopping-list">
        <div class="header">
            <router-link to="/shoppinglists" class="back">
                ‹ {{ t('cookbook', 'All lists') }}
            </router-link>
            <input
                v-model="list.name"
                class="list-name"
                type="text"
                :aria-label="t('cookbook', 'List name')"
                @change="rename"
            />
            <NcButton @click="copyAsText">
                {{ t('cookbook', 'Copy as text') }}
            </NcButton>
        </div>

        <p v-if="list.range" class="range">
            {{ list.range.start }} – {{ list.range.end }}
        </p>

        <div class="add-item">
            <input
                v-model="newItem"
                type="text"
                :placeholder="t('cookbook', 'Add an item …')"
                @keyup.enter="addItem"
            />
            <NcButton type="primary" @click="addItem">
                {{ t('cookbook', 'Add') }}
            </NcButton>
        </div>

        <section
            v-for="group in uncheckedGroups"
            :key="group.aisle"
            class="aisle-group"
        >
            <h3>{{ aisleLabel(group.aisle) }}</h3>
            <ul>
                <li v-for="item in group.items" :key="item.id" class="item">
                    <input
                        :id="'check-' + item.id"
                        class="check"
                        type="checkbox"
                        :checked="item.checked"
                        @change="toggle(item)"
                    />
                    <div class="item-body">
                        <template v-if="editingId === item.id">
                            <input
                                v-model="editingText"
                                type="text"
                                class="edit-input"
                                @keyup.enter="saveEdit(item)"
                                @keyup.esc="editingId = null"
                            />
                            <div class="edit-actions">
                                <NcButton @click="saveEdit(item)">
                                    {{ t('cookbook', 'Save') }}
                                </NcButton>
                                <NcButton @click="editingId = null">
                                    {{ t('cookbook', 'Cancel') }}
                                </NcButton>
                            </div>
                        </template>
                        <template v-else>
                            <label :for="'check-' + item.id" class="item-text">
                                {{ item.text }}
                            </label>
                            <div
                                v-if="item.recipes && item.recipes.length"
                                class="recipes"
                            >
                                {{ t('cookbook', 'From') }}:
                                {{
                                    item.recipes
                                        .map((recipe) => recipe.name)
                                        .join(', ')
                                }}
                            </div>
                        </template>
                    </div>
                    <select
                        class="aisle-select"
                        :value="item.aisle"
                        :aria-label="t('cookbook', 'Aisle')"
                        @change="move(item, $event.target.value)"
                    >
                        <option
                            v-for="aisle in aisles"
                            :key="aisle"
                            :value="aisle"
                        >
                            {{ aisleLabel(aisle) }}
                        </option>
                    </select>
                    <button
                        type="button"
                        class="icon-button"
                        :aria-label="t('cookbook', 'Edit')"
                        @click="startEdit(item)"
                    >
                        ✎
                    </button>
                    <button
                        type="button"
                        class="icon-button"
                        :aria-label="t('cookbook', 'Delete')"
                        @click="removeItem(item)"
                    >
                        ✕
                    </button>
                </li>
            </ul>
        </section>

        <section v-if="checkedItems.length" class="aisle-group checked">
            <h3>{{ t('cookbook', 'Done') }} ({{ checkedItems.length }})</h3>
            <ul>
                <li
                    v-for="item in checkedItems"
                    :key="item.id"
                    class="item checked-item"
                >
                    <input
                        class="check"
                        type="checkbox"
                        checked
                        @change="toggle(item)"
                    />
                    <span class="item-text">{{ item.text }}</span>
                    <button
                        type="button"
                        class="icon-button"
                        :aria-label="t('cookbook', 'Delete')"
                        @click="removeItem(item)"
                    >
                        ✕
                    </button>
                </li>
            </ul>
        </section>
    </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import NcButton from '@nextcloud/vue/components/NcButton';
import { showError } from '@nextcloud/dialogs';
import api from 'cookbook/js/api-interface';
import LoadingIndicator from 'cookbook/components/Utilities/LoadingIndicator.vue';
import {
    groupByAisle,
    sortShoppingItems,
} from 'cookbook/js/shoppinglist/shoppingListItems';

const t = window.t;
const route = useRoute();

const list = ref(null);
const aisles = ref([
    'produce',
    'meat',
    'dairy',
    'bakery',
    'pantry',
    'frozen',
    'spices',
    'other',
]);
const loading = ref(true);
const newItem = ref('');
const editingId = ref(null);
const editingText = ref('');

const items = computed(() => list.value?.items ?? []);
const uncheckedGroups = computed(() =>
    groupByAisle(
        sortShoppingItems(
            items.value.filter((item) => !item.checked),
            aisles.value,
        ),
        aisles.value,
    ),
);
const checkedItems = computed(() =>
    sortShoppingItems(
        items.value.filter((item) => item.checked),
        aisles.value,
    ),
);

function aisleLabel(aisle) {
    const map = {
        produce: t('cookbook', 'Produce'),
        meat: t('cookbook', 'Meat & seafood'),
        dairy: t('cookbook', 'Dairy & eggs'),
        bakery: t('cookbook', 'Bakery'),
        pantry: t('cookbook', 'Pantry'),
        frozen: t('cookbook', 'Frozen'),
        spices: t('cookbook', 'Spices'),
        other: t('cookbook', 'Other'),
    };
    return map[aisle] ?? aisle;
}

async function load() {
    loading.value = true;
    try {
        const [listResponse, aisleResponse] = await Promise.all([
            api.shoppingLists.get(route.params.id),
            api.shoppingLists.getAisles(),
        ]);
        list.value = listResponse.data;
        aisles.value = aisleResponse.data?.aisles ?? aisles.value;
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not load the shopping list'),
        );
    } finally {
        loading.value = false;
    }
}

async function rename() {
    try {
        await api.shoppingLists.update(list.value.id, {
            name: list.value.name,
        });
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not rename the list'),
        );
    }
}

async function addItem() {
    const text = newItem.value.trim();
    if (!text) {
        return;
    }
    try {
        const response = await api.shoppingLists.addItem(list.value.id, {
            text,
        });
        list.value.items.push(response.data);
        newItem.value = '';
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not add the item'),
        );
    }
}

function replaceItem(updated) {
    const index = list.value.items.findIndex((item) => item.id === updated.id);
    if (index !== -1) {
        list.value.items[index] = updated;
    }
}

async function toggle(item) {
    try {
        const response = await api.shoppingLists.updateItem(
            list.value.id,
            item.id,
            {
                checked: !item.checked,
            },
        );
        replaceItem(response.data);
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not update the item'),
        );
    }
}

async function move(item, aisle) {
    try {
        const response = await api.shoppingLists.moveItem(
            list.value.id,
            item.id,
            aisle,
        );
        replaceItem(response.data);
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not move the item'),
        );
    }
}

function startEdit(item) {
    editingId.value = item.id;
    editingText.value = item.text;
}

async function saveEdit(item) {
    try {
        const response = await api.shoppingLists.updateItem(
            list.value.id,
            item.id,
            {
                text: editingText.value,
            },
        );
        replaceItem(response.data);
        editingId.value = null;
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not update the item'),
        );
    }
}

async function removeItem(item) {
    try {
        await api.shoppingLists.deleteItem(list.value.id, item.id);
        list.value.items = list.value.items.filter(
            (entry) => entry.id !== item.id,
        );
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not delete the item'),
        );
    }
}

async function copyAsText() {
    try {
        const response = await api.shoppingLists.text(list.value.id);
        const text =
            typeof response.data === 'string'
                ? response.data
                : JSON.stringify(response.data);
        await navigator.clipboard.writeText(text);
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not copy the list'),
        );
    }
}

watch(() => route.params.id, load);

onMounted(load);
</script>

<style scoped>
.shopping-list {
    max-width: 50rem;
    padding: 1rem;
    margin: 0 auto;
    overflow-y: auto;
}

.header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.back {
    color: var(--color-text-maxcontrast);
    text-decoration: none;
}

.list-name {
    min-width: 10rem;
    flex: 1;
    padding: 0.5rem;
    border: 1px solid transparent;
    border-radius: var(--border-radius);
    background: transparent;
    font-size: 1.3rem;
    font-weight: bold;
}

.list-name:hover,
.list-name:focus {
    border-color: var(--color-border);
}

.range {
    color: var(--color-text-maxcontrast);
}

.add-item {
    display: flex;
    margin: 1rem 0;
    gap: 0.5rem;
}

.add-item input {
    min-height: 2.75rem;
    flex: 1;
    padding: 0.5rem;
    font-size: 1rem;
}

.aisle-group h3 {
    padding-bottom: 0.25rem;
    border-bottom: 1px solid var(--color-border);
    margin: 1rem 0 0.25rem;
    color: var(--color-text-maxcontrast);
    font-size: 0.85rem;
    text-transform: uppercase;
}

.aisle-group ul {
    padding: 0;
    margin: 0;
    list-style: none;
}

.item {
    display: flex;
    min-height: 3rem;
    align-items: center;
    padding: 0.25rem 0;
    border-bottom: 1px solid var(--color-border);
    gap: 0.5rem;
}

.check {
    width: 1.75rem;
    height: 1.75rem;
    flex-shrink: 0;
}

.item-body {
    min-width: 0;
    flex: 1;
}

.item-text {
    display: block;
    font-size: 1.05rem;
}

.recipes {
    color: var(--color-text-maxcontrast);
    font-size: 0.8rem;
}

.aisle-select {
    max-width: 9rem;
    min-height: 2.5rem;
}

.icon-button {
    min-width: 2.5rem;
    min-height: 2.5rem;
    border: none;
    border-radius: var(--border-radius);
    background: none;
    cursor: pointer;
    font-size: 1.1rem;
}

.icon-button:hover {
    background: var(--color-background-hover);
}

.checked-item {
    opacity: 0.6;
}

.checked-item .item-text {
    flex: 1;
    text-decoration: line-through;
}

.edit-input {
    width: 100%;
    padding: 0.4rem;
}

.edit-actions {
    display: flex;
    margin-top: 0.25rem;
    gap: 0.35rem;
}

@media (max-width: 500px) {
    .aisle-select {
        max-width: 6.5rem;
    }
}
</style>
