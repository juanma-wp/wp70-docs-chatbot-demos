# Docs Chatbot — Core AI Client (demo 1)

Front-end docs chatbot built **directly on WordPress 7.0 core**: the AI Client
(`wp_ai_client_prompt()`) plus the Abilities API. No bundled SDK, no substrate
plugin, no build step.

This is the modernized version of the approach in
[felixarntz/wp-ai-sdk-chatbot-demo](https://github.com/felixarntz/wp-ai-sdk-chatbot-demo):
that demo targets WP 6.8 (admin-side, bundles the PHP AI Client). On 7.0 the
SDK is core, so the whole agent loop is ~40 lines:

1. `includes/abilities.php` registers `docs-demo-one/search-docs` (a `WP_Query`
   search returning title/excerpt/URL).
2. `includes/class-dcac-agent-loop.php` prompts via `wp_ai_client_prompt()`
   with `using_abilities()`; core's `WP_AI_Client_Ability_Function_Resolver`
   executes the function calls the model makes, and the loop feeds results
   back until the model answers in text (max 5 turns).
3. `includes/class-dcac-chat-rest-route.php` exposes
   `POST /wp-json/docs-chatbot/v1/chat` — **stateless**, the widget sends the
   full history each turn.
4. `includes/widget.php` + `assets/` render the chat widget with the
   Interactivity API (plain ES module, no webpack).

## Setup (WordPress Studio)

1. Create a Studio site (WP 7.0.1) and symlink this folder into it:
   `ln -s "$(pwd)" <studio-site>/wp-content/plugins/docs-chatbot-ai-client`
2. Activate **Docs Chatbot — Core AI Client**.
3. Seed the sample docs from the Studio CLI:
   `wp eval-file ../sample-docs/seed-docs.php` (path relative to where you run it).
4. Add an AI provider API key in wp-admin (WP 7.0 core AI/Connectors settings).
5. Log in, visit the front end, click the 💬 button, ask:
   *“How do I show 10 notes with a shortcode?”*

Fallback without Studio: `npx @wordpress/env start` in this folder
(`.wp-env.json` pins WP 7.0.1).

## Model selection

The loop prefers proven, non-thinking models (`MODEL_PREFERENCE` in
`class-dcac-agent-loop.php`: claude-haiku-4-5 → claude-sonnet-4-5 →
gpt-4o-mini → gemini-2.0-flash), falling back to whatever suitable model is
configured. Two deliberate choices behind that:

- **No thinking-by-default models**: current WordPress AI provider plugins
  don't round-trip thinking-block signatures yet
  ([ai-provider-for-anthropic#20](https://github.com/WordPress/ai-provider-for-anthropic/pull/20)),
  which 400s multi-turn tool loops. A few-months-old model is fine for a
  docs chatbot.
- **No sampling parameters** (`temperature` etc.) — some models hard-reject
  them.

Override the preference via the `dcac_model_preference` filter (model IDs or
`[provider, model]` tuples, in order).

## Access control

By default only logged-in users (`read` capability) can chat. To open it to
anonymous visitors — every message spends AI provider credits — add:

```php
add_filter( 'dcac_chat_permission', '__return_true' );
```
