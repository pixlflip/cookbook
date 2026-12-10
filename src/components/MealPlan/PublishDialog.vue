<!--
SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors

SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later
-->

<template>
    <NcDialog
        :open="open"
        :name="t('cookbook', 'Publish meal plan to calendar')"
        @update:open="$emit('close')"
    >
        <div class="publish-form">
            <p>
                {{ t('cookbook', 'Date range') }}:
                <strong>{{ start }} – {{ end }}</strong>
            </p>

            <label>
                {{ t('cookbook', 'Calendar') }}
                <select v-model="selectedCalendar">
                    <option value="">
                        {{ t('cookbook', 'Please select a calendar') }}
                    </option>
                    <option
                        v-for="calendar in calendars"
                        :key="calendar.uri"
                        :value="calendar.uri"
                    >
                        {{ calendar.name }}
                    </option>
                </select>
            </label>

            <p v-if="!loading && calendars.length === 0" class="empty">
                {{
                    t(
                        'cookbook',
                        'No writable calendar was found. Create a calendar in the Calendar app first.',
                    )
                }}
            </p>

            <p v-if="result" class="result">
                {{ t('cookbook', 'Created') }}: {{ result.created }},
                {{ t('cookbook', 'Updated') }}: {{ result.updated }},
                {{ t('cookbook', 'Unchanged') }}: {{ result.unchanged }},
                {{ t('cookbook', 'Deleted') }}: {{ result.deleted }}
                <span v-if="result.errors && result.errors.length">
                    <br />{{ t('cookbook', 'Errors') }}:
                    {{ result.errors.join('; ') }}
                </span>
            </p>
        </div>

        <template #actions>
            <NcButton @click="$emit('close')">
                {{ t('cookbook', 'Close') }}
            </NcButton>
            <NcButton
                type="primary"
                :disabled="!selectedCalendar || publishing"
                @click="publish"
            >
                {{ t('cookbook', 'Publish') }}
            </NcButton>
        </template>
    </NcDialog>
</template>

<script setup>
import { ref, watch } from 'vue';
import NcButton from '@nextcloud/vue/components/NcButton';
import NcDialog from '@nextcloud/vue/components/NcDialog';
import { showError } from '@nextcloud/dialogs';
import api from 'cookbook/js/api-interface';

const t = window.t;

const props = defineProps({
    open: { type: Boolean, default: false },
    start: { type: String, required: true },
    end: { type: String, required: true },
});

defineEmits(['close']);

const calendars = ref([]);
const selectedCalendar = ref('');
const loading = ref(false);
const publishing = ref(false);
const result = ref(null);

async function loadCalendars() {
    loading.value = true;
    result.value = null;
    try {
        const response = await api.calendars.getAll();
        calendars.value = response.data?.calendars ?? [];
        selectedCalendar.value =
            response.data?.lastCalendar || calendars.value[0]?.uri || '';
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not load calendars'),
        );
    } finally {
        loading.value = false;
    }
}

async function publish() {
    publishing.value = true;
    try {
        const response = await api.calendars.publish({
            start: props.start,
            end: props.end,
            calendarUri: selectedCalendar.value,
        });
        result.value = response.data;
    } catch (error) {
        showError(
            error?.response?.data?.msg ??
                t('cookbook', 'Could not publish the meal plan'),
        );
    } finally {
        publishing.value = false;
    }
}

watch(
    () => props.open,
    (open) => {
        if (open) {
            loadCalendars();
        }
    },
);
</script>

<style scoped>
.publish-form {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.publish-form label {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.publish-form select {
    max-width: 30rem;
    padding: 0.4rem;
}

.empty {
    color: var(--color-text-maxcontrast);
}

.result {
    padding: 0.5rem;
    border-radius: var(--border-radius);
    background: var(--color-background-dark);
}
</style>
