<!--
SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors

SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later
-->

<template>
    <div class="shopping-lists">
        <h2>{{ t('cookbook', 'Shopping lists') }}</h2>

        <section class="generate">
            <h3>{{ t('cookbook', 'Generate from meal plan') }}</h3>
            <div class="generate-fields">
                <label>
                    {{ t('cookbook', 'From') }}
                    <input v-model="range.start" type="date" />
                </label>
                <label>
                    {{ t('cookbook', 'To') }}
                    <input v-model="range.end" type="date" />
                </label>
                <label>
                    {{ t('cookbook', 'Name (optional)') }}
                    <input v-model="newName" type="text" />
                </label>
                <NcButton
                    type="primary"
                    :disabled="generating"
                    @click="generate"
                >
                    {{ t('cookbook', 'Generate shopping list') }}
                </NcButton>
            </div>
        </section>

        <div class="list-header">
            <h3>{{ t('cookbook', 'Your lists') }}</h3>
            <NcButton @click="createEmpty">
                {{ t('cookbook', 'New empty list') }}
            </NcButton>
        </div>

        <p v-if="lists.length === 0" class="empty">
            {{ t('cookbook', 'No shopping lists yet.') }}
        </p>

        <ul class="lists">
            <li v-for="list in lists" :key="list.id" class="list-card">
                <router-link
                    :to="'/shoppinglists/' + list.id"
                    class="list-link"
                >
                    <strong>{{ list.name }}</strong>
                    <span v-if="list.range" class="range">
                        {{ list.range.start }} – {{ list.range.end }}
                    </span>
                    <span class="counts">
                        {{ list.checkedCount }} / {{ list.itemCount }}
                        {{ t('cookbook', 'items') }}
                    </span>
                </router-link>
                <div class="list-actions">
                    <NcButton @click="rename(list)">
                        {{ t('cookbook', 'Rename') }}
                    </NcButton>
                    <NcButton type="error" @click="remove(list)">
                        {{ t('cookbook', 'Delete') }}
                    </NcButton>
                </div>
            </li>
        </ul>
    </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import NcButton from '@nextcloud/vue/components/NcButton';
import { showError } from '@nextcloud/dialogs';
import api from 'cookbook/js/api-interface';
import { toIsoDate, weekDays } from 'cookbook/js/mealplan/dateUtils';

const t = window.t;
const router = useRouter();

const lists = ref([]);
const newName = ref('');
const generating = ref(false);
const range = reactive({ start: '', end: '' });

function setDefaultRange() {
    const days = weekDays(new Date());
    range.start = toIsoDate(days[0]);
    range.end = toIsoDate(days[6]);
}

async function loadLists() {
    try {
        const response = await api.shoppingLists.getAll();
        lists.value = response.data ?? [];
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not load shopping lists'),
        );
    }
}

async function generate() {
    generating.value = true;
    try {
        const response = await api.shoppingLists.generate({
            start: range.start,
            end: range.end,
            name: newName.value,
        });
        newName.value = '';
        router.push('/shoppinglists/' + response.data.id);
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not generate the shopping list'),
        );
    } finally {
        generating.value = false;
    }
}

async function createEmpty() {
    try {
        const response = await api.shoppingLists.create({
            name: t('cookbook', 'New shopping list'),
        });
        router.push('/shoppinglists/' + response.data.id);
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not create the shopping list'),
        );
    }
}

async function rename(list) {
    const name = window.prompt(t('cookbook', 'New name'), list.name);
    if (!name) {
        return;
    }
    try {
        await api.shoppingLists.update(list.id, { name });
        await loadLists();
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not rename the list'),
        );
    }
}

async function remove(list) {
    if (!window.confirm(t('cookbook', 'Delete this shopping list?'))) {
        return;
    }
    try {
        await api.shoppingLists.delete(list.id);
        await loadLists();
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not delete the list'),
        );
    }
}

onMounted(() => {
    setDefaultRange();
    loadLists();
});
</script>

<style scoped>
.shopping-lists {
    padding: 1rem;
    overflow-y: auto;
}

.generate {
    padding: 0.75rem;
    border-radius: var(--border-radius-large);
    margin-bottom: 1rem;
    background: var(--color-background-dark);
}

.generate-fields {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: 0.75rem;
}

.generate-fields label {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.generate-fields input {
    padding: 0.4rem;
}

.list-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.lists {
    padding: 0;
    list-style: none;
}

.list-card {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    padding: 0.75rem;
    border: 1px solid var(--color-border);
    border-radius: var(--border-radius-large);
    margin-bottom: 0.5rem;
    background: var(--color-main-background);
    gap: 0.5rem;
}

.list-link {
    display: flex;
    min-width: 12rem;
    flex-direction: column;
    color: inherit;
    gap: 0.2rem;
    text-decoration: none;
}

.range,
.counts {
    color: var(--color-text-maxcontrast);
    font-size: 0.9rem;
}

.list-actions {
    display: flex;
    gap: 0.35rem;
}

.empty {
    color: var(--color-text-maxcontrast);
}
</style>
