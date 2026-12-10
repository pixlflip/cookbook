<!--
SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors

SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later
-->

<template>
    <NcDialog
        :open="isOpen"
        :name="t('cookbook', 'Import recipes')"
        size="normal"
        @update:open="onOpenChange"
    >
        <div class="import-dialog">
            <div class="import-tabs">
                <NcButton
                    v-for="tab in tabs"
                    :key="tab.id"
                    :variant="activeTab === tab.id ? 'primary' : 'tertiary'"
                    @click="activeTab = tab.id"
                >
                    {{ tab.label }}
                </NcButton>
            </div>

            <section v-if="activeTab === 'urls'">
                <p class="hint">
                    {{ t('cookbook', 'Paste one recipe URL per line.') }}
                </p>
                <textarea
                    v-model="urlText"
                    class="import-textarea"
                    rows="8"
                    :disabled="importing"
                    :placeholder="'https://example.com/recipe/...'"
                />
                <div class="actions">
                    <NcButton
                        variant="primary"
                        :disabled="importing || parsedUrls.length === 0"
                        @click="importUrls"
                    >
                        <template #icon>
                            <NcLoadingIcon v-if="importing" :size="20" />
                        </template>
                        {{
                            t('cookbook', 'Import {count} URLs', {
                                count: parsedUrls.length,
                            })
                        }}
                    </NcButton>
                </div>
            </section>

            <section v-else-if="activeTab === 'collection'">
                <p class="hint">
                    {{
                        t(
                            'cookbook',
                            'Paste the URL of a page that lists many recipes (a category page, a roundup or a public collection).',
                        )
                    }}
                </p>
                <div class="row">
                    <input
                        v-model="collectionUrl"
                        type="url"
                        class="import-input"
                        :disabled="collectionLoading"
                        placeholder="https://..."
                    />
                    <NcButton
                        :disabled="collectionLoading || !collectionUrl"
                        @click="findCollection"
                    >
                        <template #icon>
                            <NcLoadingIcon
                                v-if="collectionLoading"
                                :size="20"
                            />
                        </template>
                        {{ t('cookbook', 'Find recipes') }}
                    </NcButton>
                </div>
                <p v-if="collectionError" class="error">
                    {{ collectionError }}
                </p>
                <ul v-if="collectionLinks.length" class="link-list">
                    <li v-for="link in collectionLinks" :key="link.url">
                        <label>
                            <input v-model="link.checked" type="checkbox" />
                            <span class="link-title">{{ link.title }}</span>
                            <span class="link-url">{{ link.url }}</span>
                        </label>
                    </li>
                </ul>
                <div class="actions">
                    <NcButton
                        variant="primary"
                        :disabled="importing || selectedLinks.length === 0"
                        @click="importSelected"
                    >
                        {{
                            t('cookbook', 'Import selected ({count})', {
                                count: selectedLinks.length,
                            })
                        }}
                    </NcButton>
                </div>
            </section>

            <section v-else>
                <p class="hint">
                    {{
                        t(
                            'cookbook',
                            'Upload an export from another recipe app (Paprika, RecipeSage JSON-LD, generic JSON-LD).',
                        )
                    }}
                </p>
                <input type="file" @change="onFileChange" />
                <fieldset class="dup-mode">
                    <legend>
                        {{ t('cookbook', 'When a recipe already exists') }}
                    </legend>
                    <label>
                        <input
                            v-model="duplicateMode"
                            type="radio"
                            value="skip"
                        />
                        {{ t('cookbook', 'Skip duplicates') }}
                    </label>
                    <label>
                        <input
                            v-model="duplicateMode"
                            type="radio"
                            value="copy"
                        />
                        {{ t('cookbook', 'Import as copy') }}
                    </label>
                </fieldset>
                <div class="actions">
                    <NcButton
                        variant="primary"
                        :disabled="fileImporting || !selectedFile"
                        @click="importFile"
                    >
                        <template #icon>
                            <NcLoadingIcon v-if="fileImporting" :size="20" />
                        </template>
                        {{ t('cookbook', 'Import file') }}
                    </NcButton>
                </div>
                <div v-if="fileSummary" class="summary">
                    <p>
                        {{
                            t(
                                'cookbook',
                                'Imported: {imported}, duplicates: {duplicates}, failed: {failed}',
                                {
                                    imported: fileSummary.imported,
                                    duplicates: fileSummary.duplicates,
                                    failed: fileSummary.failed,
                                },
                            )
                        }}
                    </p>
                    <ul class="import-log">
                        <li
                            v-for="(entry, i) in fileSummary.entries"
                            :key="i"
                            :class="entry.status"
                        >
                            {{ entry.name }}
                            <span v-if="entry.reason" class="log-msg">{{
                                entry.reason
                            }}</span>
                        </li>
                    </ul>
                </div>
                <p v-if="fileError" class="error">{{ fileError }}</p>
            </section>

            <ul v-if="log.length" class="import-log">
                <li v-for="(entry, i) in log" :key="i" :class="entry.status">
                    <span class="status-icon">{{
                        statusIcon(entry.status)
                    }}</span>
                    <span class="log-name">{{ entry.label }}</span>
                    <span v-if="entry.message" class="log-msg">{{
                        entry.message
                    }}</span>
                </li>
            </ul>
        </div>
    </NcDialog>
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { subscribe, unsubscribe } from '@nextcloud/event-bus';
import NcButton from '@nextcloud/vue/components/NcButton';
import NcDialog from '@nextcloud/vue/components/NcDialog';
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon';

import api from 'cookbook/js/api-interface';
import { parseUrlList } from 'cookbook/js/importHelpers';

import { SHOW_IMPORT_EVENT } from '../../composables/useImportDialog';
import { useLegacyStore } from '../../store';

const t = window.t;
const legacyStore = useLegacyStore();

interface LogEntry {
    label: string;
    status: string;
    message?: string;
}

interface CollectionLink {
    url: string;
    title: string;
    checked: boolean;
}

interface FileSummary {
    imported: number;
    duplicates: number;
    failed: number;
    entries: Array<{ name: string; status: string; reason?: string }>;
}

const tabs = [
    { id: 'urls', label: t('cookbook', 'URLs') },
    { id: 'collection', label: t('cookbook', 'Collection page') },
    { id: 'file', label: t('cookbook', 'File export') },
];

const isOpen = ref(false);
const activeTab = ref('urls');
const urlText = ref('');
const importing = ref(false);
const log = ref<LogEntry[]>([]);

const collectionUrl = ref('');
const collectionLoading = ref(false);
const collectionError = ref('');
const collectionLinks = ref<CollectionLink[]>([]);

const selectedFile = ref<File | null>(null);
const duplicateMode = ref('skip');
const fileImporting = ref(false);
const fileSummary = ref<FileSummary | null>(null);
const fileError = ref('');

const parsedUrls = computed(() => parseUrlList(urlText.value));
const selectedLinks = computed(() =>
    collectionLinks.value.filter((link) => link.checked),
);

const onOpenChange = (open: boolean) => {
    isOpen.value = open;
};

const statusIcon = (status: string): string => {
    const icons: Record<string, string> = {
        imported: '✓',
        duplicate: '=',
        failed: '✗',
        pending: '…',
    };
    return icons[status] ?? '?';
};

const importSequentially = async (urls: string[]) => {
    if (importing.value) {
        return;
    }

    importing.value = true;
    log.value = [];

    for (const url of urls) {
        const entry: LogEntry = { label: url, status: 'pending' };
        log.value.push(entry);

        try {
            const response = await api.recipes.import(url);
            entry.status = 'imported';
            entry.message = response.data?.name ?? '';
        } catch (error: unknown) {
            const err = error as {
                response?: { status?: number; data?: { msg?: string } };
            };
            entry.status =
                err.response?.status === 409 ? 'duplicate' : 'failed';
            entry.message = err.response?.data?.msg ?? '';
        }

        await nextTick();
    }

    importing.value = false;
    legacyStore.setAppNavigationRefreshRequired({ isRequired: true });
};

const importUrls = () => importSequentially(parsedUrls.value);

const importSelected = () =>
    importSequentially(selectedLinks.value.map((link) => link.url));

const findCollection = async () => {
    collectionLoading.value = true;
    collectionError.value = '';
    collectionLinks.value = [];

    try {
        const response = await api.recipes.collection(collectionUrl.value);
        collectionLinks.value = (response.data?.links ?? []).map(
            (link: { url: string; title: string }) => ({
                url: link.url,
                title: link.title,
                checked: true,
            }),
        );

        if (collectionLinks.value.length === 0) {
            collectionError.value = t(
                'cookbook',
                'No recipe links were found on that page.',
            );
        }
    } catch (error: unknown) {
        const err = error as { response?: { data?: { msg?: string } } };
        collectionError.value =
            err.response?.data?.msg ??
            t('cookbook', 'Could not load the page.');
    } finally {
        collectionLoading.value = false;
    }
};

const onFileChange = (event: Event) => {
    const input = event.target as HTMLInputElement;
    selectedFile.value = input.files?.[0] ?? null;
    fileSummary.value = null;
    fileError.value = '';
};

const importFile = async () => {
    if (!selectedFile.value) {
        return;
    }

    fileImporting.value = true;
    fileSummary.value = null;
    fileError.value = '';

    try {
        const response = await api.recipes.importFile(
            selectedFile.value,
            duplicateMode.value,
        );
        fileSummary.value = response.data as FileSummary;
        legacyStore.setAppNavigationRefreshRequired({ isRequired: true });
    } catch (error: unknown) {
        const err = error as { response?: { data?: { msg?: string } } };
        fileError.value =
            err.response?.data?.msg ??
            t('cookbook', 'The file could not be imported.');
    } finally {
        fileImporting.value = false;
    }
};

const handleShowImport = () => {
    isOpen.value = true;
};

onMounted(() => {
    subscribe(SHOW_IMPORT_EVENT, handleShowImport);
});

onBeforeUnmount(() => {
    unsubscribe(SHOW_IMPORT_EVENT, handleShowImport);
});
</script>

<script lang="ts">
export default {
    name: 'ImportDialog',
};
</script>

<style scoped>
.import-dialog {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.import-tabs {
    display: flex;
    gap: 8px;
}

.import-textarea {
    width: 100%;
    box-sizing: border-box;
    font-family: monospace;
}

.import-input {
    flex: 1;
}

.row {
    display: flex;
    gap: 8px;
}

.actions {
    display: flex;
    justify-content: flex-end;
    margin-top: 8px;
}

.hint {
    color: var(--color-text-maxcontrast);
}

.error {
    color: var(--color-error);
}

.dup-mode {
    display: flex;
    flex-direction: column;
    border: none;
    margin: 12px 0;
    gap: 4px;
}

.link-list,
.import-log {
    max-height: 320px;
    padding: 0;
    margin: 0;
    list-style: none;
    overflow-y: auto;
}

.link-list li label {
    display: flex;
    align-items: baseline;
    gap: 8px;
}

.link-url {
    overflow: hidden;
    color: var(--color-text-maxcontrast);
    text-overflow: ellipsis;
}

.import-log li {
    padding: 4px 0;
    border-bottom: 1px solid var(--color-border);
}

.import-log li.imported .status-icon {
    color: var(--color-success);
}

.import-log li.failed .status-icon {
    color: var(--color-error);
}

.status-icon {
    font-weight: bold;
    margin-inline-end: 6px;
}

.log-msg {
    color: var(--color-text-maxcontrast);
    margin-inline-start: 6px;
}
</style>
