# CLAUDE.md — wp70-docs-chatbot-demos

Two demo plugins (one per WordPress-native AI stack) implementing the same
front-end docs chatbot on WP 7.0. See README.md for architecture and the
Playground smoke-test harness (`verify-blueprint.json` + `smoke-tests.php`).

## Rules learned from corrections

- **Never set optional sampling parameters (`temperature`, `top_p`, `top_k`,
  penalties) in provider-agnostic AI code.** Some models hard-reject them —
  e.g. newer OpenAI models return `Bad Request (400): 'temperature' is
  deprecated for this model`. Let the provider defaults apply; only the
  prompt, system instruction, and tool declarations are safe everywhere.
- `wp_register_ability()` takes **`execute_callback`**, not `callback` —
  core rejects the registration otherwise ("must contain a valid
  `execute_callback`").
- **Prefer proven non-thinking models over runtime workarounds.** Current
  WordPress AI provider plugins don't round-trip thinking-block signatures
  (WordPress/ai-provider-for-anthropic#20), so thinking-by-default models 400
  multi-turn tool loops with `thinking.signature: Field required`. Both demos
  therefore default to older models (`MODEL_PREFERENCE` in demo 1's agent
  loop, `DCAA_PREFERRED_MODELS` in demo 2's autoselect) instead of stripping
  thought parts in code. Only move the defaults to thinking models after #20
  ships.
- **Agents API (pinned to a main commit, not v0.5.1)** — three integration
  facts learned by hitting them, all handled in demo 2:
  - `wp_agents_api_init` can fire before AI provider plugins register on
    `init` prio 5 → never resolve provider/model at agent registration;
    resolve at request time in the chat runtime.
  - The default chat handler sends raw ability names (`ns/name`) as tool
    names; providers reject the slash (`tools.0.custom.name` 400). Demo 2
    registers its own runtime (`DCAA_Chat_Runtime`) that declares tools under
    safe names (`ns__name`) with the real name in the declaration's `ability`
    field, which the substrate's executor dispatches on.
  - Conversation persistence is opt-in:
    `add_filter( 'agents_api_enable_default_conversation_store', '__return_true' )`
    — without it `session_id` round-trips but context is lost between turns.
- Smoke tests must run **inside** WordPress (`wp eval-file` via a Playground
  blueprint step) — curl-based wp-login flows don't work against php-wasm,
  and Playground's `--login` flag only authenticates browser sessions.
