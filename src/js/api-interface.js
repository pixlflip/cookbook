// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

import axios from '@nextcloud/axios';

import { generateUrl } from '@nextcloud/router';

const instance = axios;

const baseUrl = `${generateUrl('apps/cookbook')}/webapp`;
const apiV1Url = `${generateUrl('apps/cookbook')}/api/v1`;

const apiInterfaceConfig = {
    app: null,
};

export function setApp(app) {
    apiInterfaceConfig.app = app;
}

// Add a debug log for every request
instance.interceptors.request.use((config) => {
    apiInterfaceConfig.app.$log.debug(
        `[axios] Making "${config.method}" request to "${config.url}"`,
        config,
    );
    const contentType = config.headers['Content-Type'];
    if (
        contentType &&
        !['application/json', 'text/json'].includes(contentType)
    ) {
        apiInterfaceConfig.app.$log.warn(
            `[axios] Request to "${config.url}" is using Content-Type "${contentType}", not JSON`,
        );
    }
    return config;
});

instance.interceptors.response.use(
    (response) => {
        apiInterfaceConfig.app.$log.debug(
            '[axios] Received response',
            response,
        );
        return response;
    },
    (error) => {
        apiInterfaceConfig.app.$log.warn('[axios] Received error', error);
        return Promise.reject(error);
    },
);

axios.defaults.headers.common.Accept = 'application/json';

function createNewRecipe(recipe) {
    return instance.post(`${baseUrl}/recipes`, recipe);
}

function getRecipe(id) {
    return instance.get(`${baseUrl}/recipes/${id}`);
}

function getAllRecipes() {
    return instance.get(`${baseUrl}/recipes`);
}

function getAllRecipesOfCategory(categoryName) {
    return instance.get(`${baseUrl}/category/${categoryName}`);
}

function getAllRecipesWithTag(tags) {
    return instance.get(`${baseUrl}/tags/${tags}`);
}

function searchRecipes(search) {
    return instance.get(`${baseUrl}/search/${search}`);
}

function updateRecipe(id, recipe) {
    return instance.put(`${baseUrl}/recipes/${id}`, recipe);
}

function deleteRecipe(id) {
    return instance.delete(`${baseUrl}/recipes/${id}`);
}

function importRecipe(url) {
    return instance.post(`${baseUrl}/import`, `url=${url}`);
}

function importRecipesBulk(urls) {
    return instance.post(`${apiV1Url}/import/bulk`, { urls });
}

function extractCollection(url) {
    return instance.post(`${apiV1Url}/import/collection`, { url });
}

function importRecipesFile(file, duplicateMode = 'skip') {
    const data = new FormData();
    data.append('file', file);
    data.append('duplicateMode', duplicateMode);
    return instance.post(`${apiV1Url}/import/file`, data);
}

function getAllCategories() {
    return instance.get(`${baseUrl}/categories`);
}

function updateCategoryName(oldName, newName) {
    return instance.put(`${baseUrl}/category/${encodeURIComponent(oldName)}`, {
        name: newName,
    });
}

function getAllKeywords() {
    return instance.get(`${baseUrl}/keywords`);
}

function getConfig() {
    return instance.get(`${baseUrl}/config`);
}

function updatePrintImageSetting(enabled) {
    return instance.post(`${baseUrl}/config`, { print_image: enabled ? 1 : 0 });
}

function updateUpdateInterval(newInterval) {
    return instance.post(`${baseUrl}/config`, { update_interval: newInterval });
}

function updateRecipeDirectory(newDir) {
    return instance.post(`${baseUrl}/config`, { folder: newDir });
}

function updateVisibleInfoBlocks(visibleInfoBlocks) {
    return instance.post(`${baseUrl}/config`, { visibleInfoBlocks });
}

function reindex() {
    return instance.post(`${baseUrl}/reindex`);
}

// Meal plan
function getMealPlan(params = {}) {
    return instance.get(`${apiV1Url}/mealplan`, { params });
}

function createMealPlanEntry(entry) {
    return instance.post(`${apiV1Url}/mealplan`, entry);
}

function updateMealPlanEntry(id, entry) {
    return instance.put(
        `${apiV1Url}/mealplan/${encodeURIComponent(id)}`,
        entry,
    );
}

function deleteMealPlanEntry(id) {
    return instance.delete(`${apiV1Url}/mealplan/${encodeURIComponent(id)}`);
}

function getMealPlanSettings() {
    return instance.get(`${apiV1Url}/mealplan/settings`);
}

function updateMealPlanSettings(settings) {
    return instance.post(`${apiV1Url}/mealplan/settings`, settings);
}

// Shopping lists
function getShoppingLists() {
    return instance.get(`${apiV1Url}/shoppinglists`);
}

function getShoppingList(id) {
    return instance.get(`${apiV1Url}/shoppinglists/${encodeURIComponent(id)}`);
}

function createShoppingList(data) {
    return instance.post(`${apiV1Url}/shoppinglists`, data);
}

function updateShoppingList(id, data) {
    return instance.put(
        `${apiV1Url}/shoppinglists/${encodeURIComponent(id)}`,
        data,
    );
}

function deleteShoppingList(id) {
    return instance.delete(
        `${apiV1Url}/shoppinglists/${encodeURIComponent(id)}`,
    );
}

function generateShoppingList(data) {
    return instance.post(`${apiV1Url}/shoppinglists/generate`, data);
}

function addShoppingListItem(id, data) {
    return instance.post(
        `${apiV1Url}/shoppinglists/${encodeURIComponent(id)}/items`,
        data,
    );
}

function updateShoppingListItem(id, itemId, data) {
    return instance.put(
        `${apiV1Url}/shoppinglists/${encodeURIComponent(id)}/items/${encodeURIComponent(itemId)}`,
        data,
    );
}

function deleteShoppingListItem(id, itemId) {
    return instance.delete(
        `${apiV1Url}/shoppinglists/${encodeURIComponent(id)}/items/${encodeURIComponent(itemId)}`,
    );
}

function moveShoppingListItem(id, itemId, aisle) {
    return instance.post(
        `${apiV1Url}/shoppinglists/${encodeURIComponent(id)}/items/${encodeURIComponent(itemId)}/aisle`,
        { aisle },
    );
}

function getShoppingListText(id) {
    return instance.get(
        `${apiV1Url}/shoppinglists/${encodeURIComponent(id)}/export`,
        { responseType: 'text' },
    );
}

function getAisles() {
    return instance.get(`${apiV1Url}/shoppinglists/aisles`);
}

// Calendars
function getCalendars() {
    return instance.get(`${apiV1Url}/calendars`);
}

function publishMealPlan(data) {
    return instance.post(`${apiV1Url}/calendars/publish`, data);
}

export default {
    recipes: {
        create: createNewRecipe,
        getAll: getAllRecipes,
        get: getRecipe,
        allInCategory: getAllRecipesOfCategory,
        allWithTag: getAllRecipesWithTag,
        search: searchRecipes,
        update: updateRecipe,
        delete: deleteRecipe,
        import: importRecipe,
        importBulk: importRecipesBulk,
        collection: extractCollection,
        importFile: importRecipesFile,
        reindex,
    },
    mealPlan: {
        getAll: getMealPlan,
        create: createMealPlanEntry,
        update: updateMealPlanEntry,
        delete: deleteMealPlanEntry,
        getSettings: getMealPlanSettings,
        updateSettings: updateMealPlanSettings,
    },
    shoppingLists: {
        getAll: getShoppingLists,
        get: getShoppingList,
        create: createShoppingList,
        update: updateShoppingList,
        delete: deleteShoppingList,
        generate: generateShoppingList,
        addItem: addShoppingListItem,
        updateItem: updateShoppingListItem,
        deleteItem: deleteShoppingListItem,
        moveItem: moveShoppingListItem,
        text: getShoppingListText,
        getAisles,
    },
    calendars: {
        getAll: getCalendars,
        publish: publishMealPlan,
    },
    categories: {
        getAll: getAllCategories,
        update: updateCategoryName,
    },
    keywords: {
        getAll: getAllKeywords,
    },
    config: {
        get: getConfig,
        directory: {
            update: updateRecipeDirectory,
        },
        printImage: {
            update: updatePrintImageSetting,
        },
        updateInterval: {
            update: updateUpdateInterval,
        },
        visibleInfoBlocks: {
            update: updateVisibleInfoBlocks,
        },
    },
};
