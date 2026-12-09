# Test coverage

Run from the Drupal web directory, e.g.
`../vendor/bin/phpunit -c core modules/contrib/json_field_processor/tests`.
CI runs them on every supported Drupal and PHP version through
`digitalutsc/reusable_workflows` (`.github/workflows/ci.yml`).

## Kernel: `tests/src/Kernel/JsonFieldProcessorTest.php`

Index: Search API database backend, node datasource, a JSON field (`field_fits`).

| Test | What it checks |
| --- | --- |
| `testValuesFromJson` | A string, a number and a boolean give one value each; a list of scalars gives one value per element; an object is flattened into one `key: value` string; a path that finds nothing gives no value. The item is then indexed and found by searching each kind of value. |
| `testFreshProcessorInstance` | A new processor instance indexes values without `getPropertyDefinitions()` having run first. |
| `testMalformedPath` | A configuration whose JSON path isn't valid JMESPath leaves its field empty, logs a warning, and the item (with its other fields) is still indexed. |
| `testEmptyAndInvalidJson` | No JSON, an empty string, text that isn't JSON, `null`, `[]` and `{}` give no values and no errors. |
| `testDeleteRemovesIndexField` | Deleting a configuration removes its field from the index, and only that field. |
| `testConfigSchema` | The configuration entities have a schema and match it. |
| `testAccess` | "Administer" allows everything; "View", "Edit" and "Delete" allow only that operation; nobody else may edit. |

## Functional: `tests/src/Functional/JSONFieldProcessorConfigEntityTest.php`

| Test | What it checks |
| --- | --- |
| `testManageConfigurations` | Anonymous users and users without permission get 403 on the list and add pages; an administrator adds two configurations, sees them listed with edit and delete links, finds the saved values on the edit form, and deletes one through the delete page (whose Cancel link goes back to the list). |
| `testValidation` | The add form refuses a malformed JSON path, a field that doesn't exist, and a field that isn't a JSON field, and saves nothing. |
| `testOperationPermissions` | The "Edit" permission opens the edit page but not the delete page; the "Delete" permission the reverse. |
