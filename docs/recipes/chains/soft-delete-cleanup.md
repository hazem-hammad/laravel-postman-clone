# Chain recipe — Soft-delete cleanup

End-to-end tests leak. After a few CI runs, your staging DB is full
of `test-fixture-*` rows that never got cleaned up because a test
crashed mid-flight, an assertion bailed out before teardown, or
someone wrote the setup but skipped the teardown.

The fix is a maintenance chain that fetches every dangling test row
and deletes them one at a time. This recipe shows the smallest version
of that flow.

## v0.6 limitation: no loop step

The v0.6 chain DSL has no `loop` / `while` step (parking-lot for v0.7),
so this recipe deletes **one** id — `$.ids[0]` from the list endpoint.
The path is deliberately written so that v0.7's loop step can iterate
the same chain over `$.ids[*]` with a one-line change:

```diff
- jsonpath: $.ids[0]
+ jsonpath: $.ids[*]    # v0.7: every id, one delete request each
```

If you need full iteration today, wrap the chain in a shell loop:

```bash
while php artisan postman-clone:chain:run soft-delete-cleanup; do :; done
```

Each invocation deletes one row; when the list endpoint returns an
empty `ids` array the extract step fails (because `$.ids[0]` is null)
and the loop exits.

## Chain

[`soft-delete-cleanup.chain.yml`](soft-delete-cleanup.chain.yml)

```yaml
steps:
  - type: request          # GET /tests/cleanup/list  → { ids: [...] }
    name: List cleanup candidates
    request_id: recipe-cleanup-list

  - type: extract          # pull the first id into `id`
    name: Capture first id
    source: last_response.body
    jsonpath: $.ids[0]
    as: id

  - type: request          # DELETE /tests/cleanup/{{id}}
    name: Delete the candidate
    request_id: recipe-cleanup-delete

  - type: assert
    name: Delete returned 204
    matchers:
      - kind: status
        operator: equals
        expected: 204
```

## How it works

1. **List cleanup candidates** hits the list endpoint to get every
   row marked for cleanup. The response is `{ "ids": ["abc",
   "def", ...] }`.
2. **Capture first id** reads `$.ids[0]` — the first element of the
   `ids` array — into the chain-local `id`.
3. **Delete the candidate** runs `recipe-cleanup-delete`, whose URL
   contains `{{id}}`. Substitution resolves it to the value just
   captured.
4. **Delete returned 204** is the final assertion. If the row was
   already gone (404) or required different auth (403), the chain
   fails loudly instead of silently leaving the row behind.

## Why a dedicated cleanup endpoint?

You usually shouldn't expose `/tests/cleanup/*` in production. Either
gate it behind a feature flag or `env('APP_ENV') === 'testing'`, or
move the cleanup chain to a maintenance script that calls the same
soft-delete service the endpoints would call. The chain doesn't care
which — it just needs a list endpoint and a delete endpoint to wire
together.
