<!--
SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors

SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later
-->

<template>
    <div class="meal-plan">
        <div class="toolbar">
            <div class="navigation">
                <NcButton
                    :aria-label="t('cookbook', 'Previous')"
                    @click="shift(-1)"
                >
                    ‹
                </NcButton>
                <NcButton @click="goToToday">{{
                    t('cookbook', 'Today')
                }}</NcButton>
                <NcButton :aria-label="t('cookbook', 'Next')" @click="shift(1)">
                    ›
                </NcButton>
            </div>

            <h2 class="range-label">{{ rangeLabel }}</h2>

            <div class="view-switch">
                <NcButton
                    :type="mode === 'week' ? 'primary' : 'secondary'"
                    @click="mode = 'week'"
                >
                    {{ t('cookbook', 'Week') }}
                </NcButton>
                <NcButton
                    :type="mode === 'month' ? 'primary' : 'secondary'"
                    @click="mode = 'month'"
                >
                    {{ t('cookbook', 'Month') }}
                </NcButton>
            </div>

            <div class="actions">
                <NcButton @click="settingsOpen = true">
                    {{ t('cookbook', 'Settings') }}
                </NcButton>
                <NcButton type="primary" @click="publishOpen = true">
                    {{ t('cookbook', 'Publish to calendar') }}
                </NcButton>
            </div>
        </div>

        <div v-if="loading" class="loading">
            <LoadingIndicator :size="40" :delay="300" />
        </div>

        <div v-else-if="mode === 'week'" class="week-view">
            <div v-for="day in weekDayList" :key="iso(day)" class="day-column">
                <h3 :class="{ today: isToday(day) }">
                    <span class="weekday">{{ weekdayName(day) }}</span>
                    <span class="day-number">{{ day.getDate() }}</span>
                </h3>

                <div v-for="slot in slots" :key="slot" class="slot">
                    <header>
                        <span>{{ slotLabel(slot) }}</span>
                        <button
                            type="button"
                            class="add-button"
                            :aria-label="t('cookbook', 'Add entry')"
                            @click="openAdd(day, slot)"
                        >
                            +
                        </button>
                    </header>
                    <ul>
                        <li
                            v-for="entry in entriesFor(day, slot)"
                            :key="entry.id"
                        >
                            <button
                                type="button"
                                class="entry"
                                :class="{
                                    'free-text': entry.recipeId === null,
                                }"
                                @click="openEdit(entry)"
                            >
                                <span class="entry-name">{{ entry.name }}</span>
                                <span v-if="entry.servings" class="servings">
                                    {{ entry.servings }}×
                                </span>
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <div v-else class="month-view">
            <div
                v-for="name in weekdayNames"
                :key="name"
                class="weekday-header"
            >
                {{ name }}
            </div>
            <div
                v-for="day in monthDayList"
                :key="iso(day)"
                class="month-day"
                :class="{
                    'other-month': !isSameMonth(day, cursor),
                    today: isToday(day),
                }"
            >
                <header>
                    <span>{{ day.getDate() }}</span>
                    <button
                        type="button"
                        class="add-button"
                        :aria-label="t('cookbook', 'Add entry')"
                        @click="openAdd(day, 'dinner')"
                    >
                        +
                    </button>
                </header>
                <button
                    v-for="entry in entriesForDay(day)"
                    :key="entry.id"
                    type="button"
                    class="entry compact"
                    @click="openEdit(entry)"
                >
                    <span class="slot-badge">{{ shortSlot(entry.slot) }}</span>
                    {{ entry.name }}
                </button>
            </div>
        </div>

        <MealPlanEntryDialog
            :open="entryDialogOpen"
            :entry="editingEntry"
            :default-date="newEntryDate"
            :default-slot="newEntrySlot"
            :recipes="recipes"
            :slots="slots"
            @close="entryDialogOpen = false"
            @saved="loadEntries"
        />

        <PublishDialog
            :open="publishOpen"
            :start="visibleRange.start"
            :end="visibleRange.end"
            @close="publishOpen = false"
        />

        <MealPlanSettingsDialog
            :open="settingsOpen"
            :slots="slots"
            @close="settingsOpen = false"
            @saved="loadSettings"
        />
    </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import NcButton from '@nextcloud/vue/components/NcButton';
import api from 'cookbook/js/api-interface';
import {
    addDays,
    addMonths,
    isSameDay,
    isSameMonth,
    monthGrid,
    parseIsoDate,
    toIsoDate,
    weekDays,
} from 'cookbook/js/mealplan/dateUtils';
import LoadingIndicator from 'cookbook/components/Utilities/LoadingIndicator.vue';
import MealPlanEntryDialog from './MealPlanEntryDialog.vue';
import MealPlanSettingsDialog from './MealPlanSettingsDialog.vue';
import PublishDialog from './PublishDialog.vue';

const t = window.t;

const mode = ref('week');
const cursor = ref(new Date());
const entries = ref([]);
const recipes = ref([]);
const slots = ref(['breakfast', 'lunch', 'dinner', 'snack']);
const loading = ref(false);

const entryDialogOpen = ref(false);
const editingEntry = ref(null);
const newEntryDate = ref(toIsoDate(new Date()));
const newEntrySlot = ref('dinner');
const publishOpen = ref(false);
const settingsOpen = ref(false);

const weekDayList = computed(() => weekDays(cursor.value));
const monthDayList = computed(() => monthGrid(cursor.value));
const weekdayNames = computed(() =>
    weekDays(new Date()).map((day) => weekdayName(day)),
);

const visibleRange = computed(() => {
    if (mode.value === 'week') {
        const days = weekDayList.value;
        return { start: toIsoDate(days[0]), end: toIsoDate(days[6]) };
    }

    const days = monthDayList.value;
    return { start: toIsoDate(days[0]), end: toIsoDate(days[days.length - 1]) };
});

const rangeLabel = computed(() => {
    const { start, end } = visibleRange.value;
    const startDate = parseIsoDate(start);
    const endDate = parseIsoDate(end);
    const options = { month: 'short', day: 'numeric' };
    const startText = startDate.toLocaleDateString(undefined, options);
    const endText = endDate.toLocaleDateString(undefined, {
        ...options,
        year: 'numeric',
    });
    return `${startText} – ${endText}`;
});

function iso(date) {
    return toIsoDate(date);
}

function isToday(date) {
    return isSameDay(date, new Date());
}

function weekdayName(date) {
    return date.toLocaleDateString(undefined, { weekday: 'short' });
}

function slotLabel(slot) {
    return slot.charAt(0).toUpperCase() + slot.slice(1);
}

function shortSlot(slot) {
    return slot.charAt(0).toUpperCase();
}

function entriesForDay(day) {
    const date = iso(day);
    return entries.value.filter((entry) => entry.date === date);
}

function entriesFor(day, slot) {
    const date = iso(day);
    return entries.value.filter(
        (entry) => entry.date === date && entry.slot === slot,
    );
}

function shift(direction) {
    cursor.value =
        mode.value === 'week'
            ? addDays(cursor.value, direction * 7)
            : addMonths(cursor.value, direction);
}

function goToToday() {
    cursor.value = new Date();
}

function openAdd(day, slot) {
    editingEntry.value = null;
    newEntryDate.value = iso(day);
    newEntrySlot.value = slot;
    entryDialogOpen.value = true;
}

function openEdit(entry) {
    editingEntry.value = entry;
    entryDialogOpen.value = true;
}

async function loadEntries() {
    loading.value = true;
    try {
        const response = await api.mealPlan.getAll(visibleRange.value);
        entries.value = response.data ?? [];
    } finally {
        loading.value = false;
    }
}

async function loadRecipes() {
    try {
        const response = await api.recipes.getAll();
        recipes.value = response.data ?? [];
    } catch {
        recipes.value = [];
    }
}

async function loadSettings() {
    try {
        const response = await api.mealPlan.getSettings();
        slots.value = response.data?.slots ?? slots.value;
    } catch {
        // Defaults are fine.
    }
}

watch([cursor, mode], loadEntries);
watch(mode, () => {
    cursor.value = new Date(cursor.value);
});

onMounted(() => {
    loadEntries();
    loadRecipes();
    loadSettings();
});
</script>

<style scoped>
.meal-plan {
    display: flex;
    overflow: hidden;
    height: 100%;
    flex-direction: column;
}

.toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    padding: 0.75rem 1rem;
    border-bottom: 1px solid var(--color-border);
    gap: 0.75rem;
}

.range-label {
    flex: 1;
    margin: 0;
    font-size: 1.1rem;
    white-space: nowrap;
}

.navigation,
.view-switch,
.actions {
    display: flex;
    gap: 0.35rem;
}

.loading {
    display: flex;
    justify-content: center;
    padding: 3rem;
}

.week-view {
    display: grid;
    overflow: auto;
    flex: 1;
    grid-template-columns: repeat(7, minmax(13rem, 1fr));
}

.day-column {
    min-width: 13rem;
    border-inline-end: 1px solid var(--color-border);
}

.day-column h3 {
    display: flex;
    align-items: baseline;
    padding: 0.5rem;
    border-bottom: 1px solid var(--color-border);
    margin: 0;
    background: var(--color-background-dark);
    gap: 0.4rem;
}

.day-column h3.today {
    color: var(--color-primary-element);
}

.weekday {
    font-size: 0.8rem;
    text-transform: uppercase;
}

.day-number {
    font-size: 1.2rem;
    font-weight: bold;
}

.slot header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0.3rem 0.5rem;
    border-bottom: 1px solid var(--color-border);
    color: var(--color-text-maxcontrast);
    font-size: 0.8rem;
}

.slot ul {
    min-height: 2.5rem;
    padding: 0.25rem;
    margin: 0;
    list-style: none;
}

.add-button {
    min-width: 1.75rem;
    min-height: 1.75rem;
    border: none;
    border-radius: var(--border-radius);
    background: none;
    cursor: pointer;
    font-size: 1.1rem;
}

.add-button:hover {
    background: var(--color-background-hover);
}

.entry {
    display: flex;
    width: 100%;
    min-height: 2.75rem;
    justify-content: space-between;
    padding: 0.5rem;
    border: none;
    border-radius: var(--border-radius);
    margin-bottom: 0.25rem;
    background: var(--color-primary-element-light);
    cursor: pointer;
    gap: 0.4rem;
    text-align: start;
}

.entry.free-text {
    background: var(--color-background-dark);
}

.entry-name {
    overflow: hidden;
    text-overflow: ellipsis;
}

.servings {
    color: var(--color-text-maxcontrast);
    white-space: nowrap;
}

.month-view {
    display: grid;
    overflow: auto;
    flex: 1;
    grid-auto-rows: minmax(7rem, auto);
    grid-template-columns: repeat(7, minmax(0, 1fr));
}

.weekday-header {
    padding: 0.4rem;
    background: var(--color-background-dark);
    font-size: 0.8rem;
    text-align: center;
    text-transform: uppercase;
}

.month-day {
    min-width: 0;
    padding: 0.3rem;
    border-bottom: 1px solid var(--color-border);
    border-inline-end: 1px solid var(--color-border);
}

.month-day.other-month {
    opacity: 0.5;
}

.month-day.today > header {
    color: var(--color-primary-element);
    font-weight: bold;
}

.month-day header {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.entry.compact {
    display: block;
    overflow: hidden;
    min-height: 2rem;
    padding: 0.25rem;
    font-size: 0.85rem;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.slot-badge {
    display: inline-block;
    min-width: 1.1rem;
    border-radius: 50%;
    background: var(--color-background-dark);
    font-size: 0.7rem;
    margin-inline-end: 0.25rem;
    text-align: center;
}

@media (max-width: 700px) {
    .toolbar {
        gap: 0.4rem;
    }

    .range-label {
        flex-basis: 100%;
        order: -1;
    }
}
</style>
