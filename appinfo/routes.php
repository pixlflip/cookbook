<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

/**
 * Create your routes in here. The name is the lowercase name of the controller
 * without the controller part, the stuff after the hash is the method.
 * e.g. page#index -> OCA\Cookbook\Controller\PageController->index()
 *
 * The controller class has to be registered in the application.php file since
 * it's instantiated in there
 */
return [
	'routes' => [
		/*
		 * Very important: Do not change anything here without updating the api version in MainController.
		 * If you add new features here, increase the minor version of the API.
		 * If you change the behavior or remove functionality, increase the major version there.
		 */

		// The static HTML template
		['name' => 'main#index', 'url' => '/', 'verb' => 'GET'],

		// The /webapp routes
		['name' => 'recipe#image', 'url' => '/webapp/recipes/{id}/image', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
		['name' => 'recipe#import', 'url' => '/webapp/import', 'verb' => 'POST'],
		['name' => 'recipe#category', 'url' => '/webapp/category/{category}', 'verb' => 'GET'],
		['name' => 'recipe#tags', 'url' => '/webapp/tags/{keywords}', 'verb' => 'GET'],
		['name' => 'recipe#search', 'url' => '/webapp/search/{query}', 'verb' => 'GET'],

		['name' => 'keyword#keywords', 'url' => '/webapp/keywords', 'verb' => 'GET'],

		['name' => 'category#categories', 'url' => '/webapp/categories', 'verb' => 'GET'],
		['name' => 'category#rename', 'url' => '/webapp/category/{category}', 'verb' => 'PUT'],

		['name' => 'config#list', 'url' => '/webapp/config', 'verb' => 'GET'],
		['name' => 'config#config', 'url' => '/webapp/config', 'verb' => 'POST'],
		['name' => 'config#reindex', 'url' => '/webapp/reindex', 'verb' => 'POST'],

		/* API routes */

		// Generic routes on /api
		['name' => 'util_api#getApiVersion', 'url' => '/api/version', 'verb' => 'GET'],

		// APIv1 routes under /api/v1
		['name' => 'recipe_api#image', 'url' => '/api/v1/recipes/{id}/image', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
		['name' => 'recipe_api#import', 'url' => '/api/v1/import', 'verb' => 'POST'],
		['name' => 'recipe_api#importBulk', 'url' => '/api/v1/import/bulk', 'verb' => 'POST'],
		['name' => 'recipe_api#collection', 'url' => '/api/v1/import/collection', 'verb' => 'POST'],
		['name' => 'recipe_api#importFile', 'url' => '/api/v1/import/file', 'verb' => 'POST'],
		['name' => 'recipe_api#category', 'url' => '/api/v1/category/{category}', 'verb' => 'GET'],
		['name' => 'recipe_api#tags', 'url' => '/api/v1/tags/{keywords}', 'verb' => 'GET'],
		['name' => 'recipe_api#search', 'url' => '/api/v1/search/{query}', 'verb' => 'GET'],

		['name' => 'keyword_api#keywords', 'url' => '/api/v1/keywords', 'verb' => 'GET'],

		['name' => 'category_api#categories', 'url' => '/api/v1/categories', 'verb' => 'GET'],
		['name' => 'category_api#rename', 'url' => '/api/v1/category/{category}', 'verb' => 'PUT'],

		['name' => 'config_api#list', 'url' => '/api/v1/config', 'verb' => 'GET'],
		['name' => 'config_api#config', 'url' => '/api/v1/config', 'verb' => 'POST'],
		['name' => 'config_api#reindex', 'url' => '/api/v1/reindex', 'verb' => 'POST'],

		// Meal plan
		['name' => 'meal_plan_api#index', 'url' => '/api/v1/mealplan', 'verb' => 'GET'],
		['name' => 'meal_plan_api#create', 'url' => '/api/v1/mealplan', 'verb' => 'POST'],
		['name' => 'meal_plan_api#settings', 'url' => '/api/v1/mealplan/settings', 'verb' => 'GET'],
		['name' => 'meal_plan_api#updateSettings', 'url' => '/api/v1/mealplan/settings', 'verb' => 'POST'],
		['name' => 'meal_plan_api#update', 'url' => '/api/v1/mealplan/{id}', 'verb' => 'PUT'],
		['name' => 'meal_plan_api#destroy', 'url' => '/api/v1/mealplan/{id}', 'verb' => 'DELETE'],

		// Shopping lists
		['name' => 'shopping_list_api#index', 'url' => '/api/v1/shoppinglists', 'verb' => 'GET'],
		['name' => 'shopping_list_api#create', 'url' => '/api/v1/shoppinglists', 'verb' => 'POST'],
		['name' => 'shopping_list_api#aisles', 'url' => '/api/v1/shoppinglists/aisles', 'verb' => 'GET'],
		['name' => 'shopping_list_api#generate', 'url' => '/api/v1/shoppinglists/generate', 'verb' => 'POST'],
		['name' => 'shopping_list_api#show', 'url' => '/api/v1/shoppinglists/{id}', 'verb' => 'GET'],
		['name' => 'shopping_list_api#update', 'url' => '/api/v1/shoppinglists/{id}', 'verb' => 'PUT'],
		['name' => 'shopping_list_api#destroy', 'url' => '/api/v1/shoppinglists/{id}', 'verb' => 'DELETE'],
		['name' => 'shopping_list_api#export', 'url' => '/api/v1/shoppinglists/{id}/export', 'verb' => 'GET'],
		['name' => 'shopping_list_api#addItem', 'url' => '/api/v1/shoppinglists/{id}/items', 'verb' => 'POST'],
		['name' => 'shopping_list_api#updateItem', 'url' => '/api/v1/shoppinglists/{id}/items/{itemId}', 'verb' => 'PUT'],
		['name' => 'shopping_list_api#deleteItem', 'url' => '/api/v1/shoppinglists/{id}/items/{itemId}', 'verb' => 'DELETE'],
		['name' => 'shopping_list_api#moveItem', 'url' => '/api/v1/shoppinglists/{id}/items/{itemId}/aisle', 'verb' => 'POST'],

		// Calendars
		['name' => 'calendar_api#index', 'url' => '/api/v1/calendars', 'verb' => 'GET'],
		['name' => 'calendar_api#publish', 'url' => '/api/v1/calendars/publish', 'verb' => 'POST'],

		// Preflight option for CORS API
		['name' => 'util_api#preflighted_cors', 'url' => '/api/{path}', 'verb' => 'OPTIONS', 'requirements' => ['path' => '.+']],
	],

	/* API resources */
	'resources' => [
		'recipe' => ['url' => '/webapp/recipes'],
		'recipe_api' => ['url' => '/api/v1/recipes'],
	]
];
