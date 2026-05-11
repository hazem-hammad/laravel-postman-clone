# Chain recipe — Paginated walk

Listing endpoints almost always paginate. The first request returns a
page of results plus a `next_page` cursor (token, integer, opaque
string — varies by API). The naïve Postman flow is: run the request,
read the response, copy the cursor into the URL, run it again. For an
API with ten pages, that's twenty manual context-switches.

This recipe shows how to extract `next_page` out of the response and
have the next request automatically use it.

## v0.6 limitation: no loop step

The v0.6 chain DSL has no `loop` / `while` step (parking-lot for v0.7).
This recipe therefore walks ONE page transition — first page → next
page — to prove the substitution loop works end to end. When v0.7
ships, the same two-step pair (`request` + `extract`) becomes the loop
body and the same chain walks every page automatically.

If you need true iteration today, drive the chain from a shell `while`
loop that re-runs `php artisan postman-clone:chain:run` until the
response's `next_page` is null.

## Chain

[`paginated-walk.chain.yml`](paginated-walk.chain.yml)

```yaml
steps:
  - type: set                # seed the cursor at "1"
    name: Seed page cursor
    as: page
    value: "1"

  - type: request            # GET /items?page={{page}}  → page 1
    name: First page
    request_id: recipe-items-list

  - type: extract            # pull next_page out, write it back to `page`
    name: Capture next page cursor
    source: last_response.body
    jsonpath: $.next_page
    as: page

  - type: request            # GET /items?page={{page}}  → page from response
    name: Next page
    request_id: recipe-items-list

  - type: assert
    name: Page returned 200
    matchers:
      - kind: status
        operator: equals
        expected: 200
```

## How it works

1. **Seed page cursor** uses a `set` step to write the literal `"1"`
   into the chain-local variable `page` before the first request fires.
2. **First page** runs `recipe-items-list`, whose URL contains
   `{{page}}` — substitution resolves it to `1` against the chain
   scope.
3. **Capture next page cursor** reads `$.next_page` out of the response
   body and OVERWRITES `page` with the new value. The chain-local
   scope mutates in place, so the next step sees the freshly-captured
   cursor.
4. **Next page** runs the same `recipe-items-list` request a second
   time. The substitution layer pulls the new value of `page` and the
   URL now points at the next page.
5. **Page returned 200** is the final sanity assertion.

The same pattern works for any pagination shape — `?cursor=...`,
`?after=...`, `?offset=...`. Swap the `jsonpath` for whatever the API
returns; the rest of the chain stays the same.
