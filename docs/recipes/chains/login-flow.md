# Chain recipe — Login flow

Most of your endpoints sit behind a bearer token. Without chains, you
re-paste the same token into a Postman environment variable every
morning, run a request, copy the new token out of the response, paste
it back, and only then can you actually test the endpoint you care
about. When the token expires mid-session you do the same dance again.

This recipe automates the cycle in five steps that any teammate can
re-run with one click — including in CI.

## Chain

[`login-flow.chain.yml`](login-flow.chain.yml)

```yaml
steps:
  - type: request   # 1. POST /auth/login
    name: Authenticate
    request_id: recipe-login

  - type: extract   # 2. capture the bearer
    name: Capture access token
    source: last_response.body
    jsonpath: $.token
    as: token

  - type: request   # 3. GET /me with Authorization: Bearer {{token}}
    name: Fetch current user
    request_id: recipe-me

  - type: assert    # 4. fail loudly if /me didn't return 200
    name: Me succeeded
    matchers:
      - kind: status
        operator: equals
        expected: 200

  - type: request   # 5. POST /auth/logout
    name: Log out
    request_id: recipe-logout
```

## How it works

1. **Authenticate** posts to `/auth/login` with whatever body the
   `recipe-login` Postman request already declares.
2. **Capture access token** reads `$.token` out of the JSON response
   body and writes it into the chain-local variable `token`. From this
   point on, `{{token}}` resolves to that value for the rest of the
   chain — but only this chain. Other chains never see it.
3. **Fetch current user** runs the `recipe-me` request, which has
   `Authorization: Bearer {{token}}` baked into its headers. The
   variable substitution happens at run time, so the freshly captured
   token gets used immediately.
4. **Me succeeded** is a sanity assertion. If the token is wrong, the
   chain fails here with a clear "expected 200, got 401" message
   instead of leaking a half-broken session into the logout step.
5. **Log out** posts to `/auth/logout` to invalidate the token server-
   side. Even when the assertion fails, you usually want logout to run
   anyway — set `on_fail: { policy: continue }` on the assertion step
   to skip the early-abort behavior. See `docs/specs/2026-05-11-chain-dsl.md`.

## Wiring it to your collection

The `request_id` values in the chain must match real Postman request
IDs. The shipped chain references three IDs (`recipe-login`,
`recipe-me`, `recipe-logout`) — rename them to whatever your own
collection uses, or copy the three requests from the test fixture at
`tests/Fixtures/chains/recipes/recipes-collection.postman_collection.json`.
