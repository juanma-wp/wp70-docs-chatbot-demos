# Docs Chatbot — Agents API (demo 2)

Front-end docs chatbot built on the **[Agents API](https://github.com/Automattic/agents-api)
substrate** (pinned to a main commit — see `bin/install-agents-api.sh`). The
substrate ships everything generic; this plugin declares the docs-specific
parts:

1. `includes/abilities.php` registers `docs-demo-two/search-docs` (same
   `WP_Query` search tool as demo 1, own namespace).
2. `includes/agent.php` registers the `docs-assistant` agent via
   `wp_register_agent()` (system prompt, `enabled_tools`, max turns), opts in
   to the substrate's built-in conversation store (dormant by default —
   storage policy is the consumer's call), and registers this plugin's
   runtime on the `wp_agent_chat_handler` filter.
3. `includes/class-dcaa-chat-runtime.php` is that runtime — the documented
   consumer pattern. It reuses the substrate's conversation loop, ability
   tool executor and session stores, and exists for two reasons the shipped
   default handler can't cover yet: provider/model must be resolved at
   request time (at `wp_agents_api_init` the provider registry is still
   empty), and tool names must be provider-safe (the default handler sends
   the raw ability name, and providers reject the `/` in it).
4. `includes/provider-autoselect.php` keeps it provider-agnostic: picks the
   first configured provider with a text-generation model, preferring
   non-thinking models.
5. `includes/frontend-access.php` opens the substrate's own REST route
   (`POST /wp-json/agents-api/v1/chat`) for this agent via the
   `agents_frontend_chat_rest_permission` filter.
6. `includes/widget.php` + `assets/` render the chat widget (Interactivity
   API, no build step). **Stateful**: the server persists the transcript;
   the widget only threads the returned `session_id`.

What the substrate still provides for free: the canonical `agents/chat`
ability and dispatcher, the provider-agnostic conversation loop with tool
mediation through the Abilities API, the CPT conversation store, run
control/outcomes, and the frontend REST route.

For a full React chat UI on this same substrate, see
[Extra-Chill/frontend-agent-chat](https://github.com/Extra-Chill/frontend-agent-chat)
(this demo's widget is a deliberately minimal stand-in).

## Setup (WordPress Studio)

1. Create a Studio site (WP 7.0.1) and symlink this folder into it:
   `ln -s "$(pwd)" <studio-site>/wp-content/plugins/docs-chatbot-agents-api`
2. Install the substrate: `bin/install-agents-api.sh <studio-site-path>`
3. Activate **Agents API** and **Docs Chatbot — Agents API**.
4. Seed the sample docs from the Studio CLI:
   `wp eval-file ../sample-docs/seed-docs.php`
5. Add an AI provider API key in wp-admin (WP 7.0 core AI/Connectors settings).
6. Log in, visit the front end, click 💬, ask *“How do I show 10 notes with a
   shortcode?”* — then a follow-up like *“and filtered by tag?”* to see the
   server-side session keep context.

Fallback without Studio: `npx @wordpress/env start` in this folder — the
`.wp-env.json` pins WP 7.0.1 and pulls the Agents API release zip.

## Model selection

Autoselect prefers proven, non-thinking models per provider
(`DCAA_PREFERRED_MODELS` in `provider-autoselect.php`), falling back to the
provider's first suitable model. Thinking-by-default models are avoided until
WordPress AI provider plugins round-trip thinking-block signatures
([ai-provider-for-anthropic#20](https://github.com/WordPress/ai-provider-for-anthropic/pull/20)).
Pin a specific pair with the `dcaa_provider_model` filter:

```php
add_filter( 'dcaa_provider_model', fn() => array(
	'provider' => 'anthropic',
	'model'    => 'claude-haiku-4-5',
) );
```

## Access control

By default only logged-in users (`read` capability) can chat with the agent.
To open it to anonymous visitors — every message spends AI provider credits —
add:

```php
add_filter( 'dcaa_chat_permission', '__return_true' );
```
