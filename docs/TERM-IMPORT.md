# Term import files

**Classification > Import terms** reads a CSV or JSON file holding one kind of term: tags, fandoms, characters, relationships, genres or categories. The kind is chosen on the screen, not written in the file. This describes format version 1.

## Fields

| Field | Required | Meaning |
| ----- | -------- | ------- |
| `name` | Yes | Up to 100 characters. No commas. |
| `description` | No | Up to 300 characters. Used only when the term is new. |
| `aliases` | No | Other names that lead to the same term, up to 20. Same rules as `name`. |
| `parent` | No | Characters and relationships only: the fandom it belongs to, by name or alias. The fandom must already be on the site. |

## CSV

The first line names the columns, in any order. Only `name` is required, and a column not listed above is refused. Separate several aliases with `|`.

```csv
name,description,aliases,parent
Jane Example,A made-up character,Janey|J. Example,Example Fandom
```

## JSON

```json
{
  "format": "lumora-fiction-terms",
  "version": 1,
  "terms": [
    {"name": "Jane Example", "description": "A made-up character", "aliases": ["Janey", "J. Example"], "parent": "Example Fandom"}
  ]
}
```

## Limits and matching

The file must be UTF-8, at most 512 KB and 2000 terms. Names are compared without regard to capitals or accents, as everywhere on the site. A name already on the list is not added again, but gains any new aliases. A name that is another term's alias, or an alias that already leads to another term, is reported and left alone. A row that breaks a rule is skipped and listed; the rest are still imported.
