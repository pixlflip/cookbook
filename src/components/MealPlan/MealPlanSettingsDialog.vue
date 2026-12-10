<!--
SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors

SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later
-->

<template>
    <NcDialog
        :open="open"
        :name="t('cookbook', 'Meal plan settings')"
        @update:open="$emit('close')"
    >
        <p class="hint">
            {{
                t(
                    'cookbook',
                    'Default time and duration of the calendar events for each slot.',
                )
            }}
        </p>
        <table class="settings-table">
            <thead>
                <tr>
                    <th>{{ t('cookbook', 'Slot') }}</th>
                    <th>{{ t('cookbook', 'Time') }}</th>
                    <th>{{ t('cookbook', 'Duration (minutes)') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="slot in slots" :key="slot">
                    <td>{{ slotLabel(slot) }}</td>
                    <td><input v-model="times[slot]" type="time" /></td>
                    <td>
                        <input
                            v-model.number="durations[slot]"
                            type="number"
                            min="1"
                            step="5"
                        />
                    </td>
                </tr>
            </tbody>
        </table>

        <template #actions>
            <NcButton @click="$emit('close')">
                {{ t('cookbook', 'Cancel') }}
            </NcButton>
            <NcButton type="primary" @click="save">
                {{ t('cookbook', 'Save') }}
            </NcButton>
        </template>
    </NcDialog>
</template>

<script setup>
import { reactive, watch } from 'vue';
import NcButton from '@nextcloud/vue/components/NcButton';
import NcDialog from '@nextcloud/vue/components/NcDialog';
import { showError } from '@nextcloud/dialogs';
import api from 'cookbook/js/api-interface';

const t = window.t;

const props = defineProps({
    open: { type: Boolean, default: false },
    slots: {
        type: Array,
        default: () => ['breakfast', 'lunch', 'dinner', 'snack'],
    },
});

const emit = defineEmits(['close', 'saved']);

const times = reactive({});
const durations = reactive({});

watch(
    () => props.open,
    async (open) => {
        if (!open) {
            return;
        }
        try {
            const response = await api.mealPlan.getSettings();
            Object.assign(times, response.data.slotTimes ?? {});
            Object.assign(durations, response.data.slotDurations ?? {});
        } catch (error) {
            showError(
                error?.response?.data?.msg ??
                    t('cookbook', 'Could not load settings'),
            );
        }
    },
);

function slotLabel(slot) {
    return slot.charAt(0).toUpperCase() + slot.slice(1);
}

async function save() {
    try {
        await api.mealPlan.updateSettings({
            slotTimes: { ...times },
            slotDurations: { ...durations },
        });
        emit('saved');
        emit('close');
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not save settings'),
        );
    }
}
</script>

<style scoped>
.hint {
    color: var(--color-text-maxcontrast);
}

.settings-table {
    width: 100%;
    border-collapse: collapse;
}

.settings-table th,
.settings-table td {
    padding: 0.35rem;
    text-align: start;
}

.settings-table input {
    width: 8rem;
    padding: 0.3rem;
}
</style>
