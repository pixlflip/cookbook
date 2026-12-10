<!--
SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors

SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later
-->

# Meal plan, shopping lists and calendar publishing API

All endpoints live under `/index.php/apps/cookbook/api/v1` and require an
authenticated user. JSON request bodies are expected (`Content-Type:
application/json`).

## Meal plan

| Method | Path | Description |
| --- | --- | --- |
| `GET` | `/mealplan?start=YYYY-MM-DD&end=YYYY-MM-DD` | List plan entries, optionally limited to a date range. |
| `POST` | `/mealplan` | Add an entry. |
| `PUT` | `/mealplan/{id}` | Update an entry (also used to move it to another day or slot). |
| `DELETE` | `/mealplan/{id}` | Delete an entry. |
| `GET` | `/mealplan/settings` | Default time and duration per slot. |
| `POST` | `/mealplan/settings` | Update slot times and durations. |

An entry looks like this:

```json
{
  "id": "a07951fddca23747",
  "date": "2026-12-14",
  "slot": "dinner",
  "recipeId": 106,
  "name": "All in one spaghetti",
  "servings": 6,
  "recipeYield": 6
}
```

`slot` is one of `breakfast`, `lunch`, `dinner` (the default) and `snack`.
Instead of `recipeId` an entry can carry only a `name` for free-text items
such as "Leftovers".

## Shopping lists

| Method | Path | Description |
| --- | --- | --- |
| `GET` | `/shoppinglists` | List all stored lists (metadata only). |
| `POST` | `/shoppinglists` | Create an empty list: `{"name": "..."}`. |
| `GET` | `/shoppinglists/{id}` | Fetch one list with all items. |
| `PUT` | `/shoppinglists/{id}` | Rename a list: `{"name": "..."}`. |
| `DELETE` | `/shoppinglists/{id}` | Delete a list. |
| `POST` | `/shoppinglists/generate` | Generate a list from the meal plan: `{"start": "...", "end": "...", "name": "optional"}`. |
| `POST` | `/shoppinglists/{id}/items` | Add a manual item: `{"text": "2 onions"}`. |
| `PUT` | `/shoppinglists/{id}/items/{itemId}` | Edit an item (`text`, `checked`, `aisle`). |
| `DELETE` | `/shoppinglists/{id}/items/{itemId}` | Delete an item. |
| `POST` | `/shoppinglists/{id}/items/{itemId}/aisle` | Move an item: `{"aisle": "produce"}`; the choice is remembered per ingredient name. |
| `GET` | `/shoppinglists/{id}/export` | The list as plain text (`text/plain`). |
| `GET` | `/shoppinglists/aisles` | Known aisles and the stored overrides. |

Aisles are `produce`, `meat`, `dairy`, `bakery`, `pantry`, `frozen`, `spices`
and `other`.

Generating a list collects `recipeIngredient` from every planned recipe in
the range, scales it by planned servings divided by the recipe yield, parses
each line into quantity, unit and name, merges identical ingredients and
groups the result by aisle. Lines that cannot be parsed are kept verbatim.

## Calendars

| Method | Path | Description |
| --- | --- | --- |
| `GET` | `/calendars` | Writable calendars of the current user plus the last used one. |
| `POST` | `/calendars/publish` | Publish a range: `{"start": "...", "end": "...", "calendarUri": "..."}`. |

Publishing is idempotent. Event UIDs and object URIs are stored per user, so
publishing the same range twice does not create duplicates, changed entries
are updated in place and events of entries that were removed from the plan are
deleted. The response summarises the run:

```json
{ "created": 0, "updated": 1, "unchanged": 5, "deleted": 1, "errors": [] }
```

## Storage

Meal plan, shopping lists and aisle overrides are JSON files inside the hidden
`.cookbook` folder of the configured recipe directory
(`mealplan.json`, `shopping/<id>.json`, `aisles.json`). Sharing the recipe
folder therefore shares the plan and the lists. Calendar publish state is per
user and stored in the user's app configuration.
