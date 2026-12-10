# JSON Field Processor

**JSON Field Processor** is a Drupal module that allows you to index JSON data from nodes or media entities into a Search API index.

---

## Installation

1. Install the module via Composer:
   ```bash
   composer require drupal/json_field_processor
   ```
2. Ensure the following dependencies are installed and enabled:
   - **Search API**
   - **JSON Field**

---

## Usage

1. Enable the **JSON Field Processor** module.
2. Configure the processor for your Search API index:
   - Go to your index settings and enable the **JSON Field Processor**.
3. Navigate to the module's configuration page (under Search and metadata - near search api configuration page) to add fields for indexing:
   - **Field Name**: The name of the field as it will appear in your index. This is the machine name and must be unique.
   - **JSON Path**: a [JMESPath](https://jmespath.org/) expression for the data to index, e.g. `fileinfo.md5checksum` or `identification.identity[0]."@attributes".format`. The form refuses an expression that isn't valid JMESPath.
   - **JSON Field Machine Name**: the machine name of the JSON field (a field of the JSON Field module, on a node or media type) that holds the JSON.
4. Add the configured field to your index.

If you delete a configuration entity, it will automatically delete the field from your index(s).

## What gets indexed

| The JSON path finds | Indexed as |
| --- | --- |
| a string, number or boolean | one value (`true` / `false` for booleans) |
| a list of strings, numbers or booleans | one value per element |
| an object, or a list holding objects or lists | one `key: value, key: value` string |
| nothing (or the field is empty, or isn't valid JSON) | no value |

Only nodes and media are processed. If a JSON path can't be evaluated, its field is left empty, a warning is logged once (channel `json_field_processor`), and the rest of the item is indexed as usual.

After updating to this version, reindex the indexes that use the processor: lists used to be indexed as one `0: "a", 1: "b"` string.

## Permissions

* **Administer JSON Field Processor**: everything, including the list page and adding configurations.
* **View / Edit / Delete JSON Field Processor configurations**: that operation on an existing configuration.
