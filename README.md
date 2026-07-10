# WP 7.0 Docs Chatbot Demos

Two working implementations of the same feature — a **front-end chatbot that
answers questions about the site's documentation** — built on the two
WordPress-native AI stacks available as of WordPress 7.0. Same use case, same
search tool, same widget UX; only the substrate changes.

| | `demo-ai-client-chatbot/` | `demo-agents-api-chatbot/` |
|---|---|---|
| Stack | WP 7.0 **core only**: AI Client (`wp_ai_client_prompt()`) + Abilities API | [Automattic/agents-api](https://github.com/Automattic/agents-api) (v0.5.1) on top of the same core APIs |
| Lineage | Modernized [felixarntz/wp-ai-sdk-chatbot-demo](https://github.com/felixarntz/wp-ai-sdk-chatbot-demo) (WP 6.8, admin-side, bundled SDK → now core, front-end, no bundling) | The stack behind [Extra-Chill/frontend-agent-chat](https://github.com/Extra-Chill/frontend-agent-chat) and “Intelligence” |
| Extra plugins | None | Agents API |
| Agent loop | ~40 lines you own (`DCAC_Agent_Loop`): prompt → `WP_AI_Client_Ability_Function_Resolver` executes tool calls → repeat | Substrate-owned (`WP_Agent_Default_Chat_Handler` behind the canonical `agents/chat` ability) |
| Conversation state | **Stateless** — widget resends full history each turn | **Server-side sessions** — widget threads a `session_id`, transcript persisted by the substrate |
| Chat endpoint | Your own: `POST /wp-json/docs-chatbot/v1/chat` | Substrate's: `POST /wp-json/agents-api/v1/chat` (opened per-agent via `agents_frontend_chat_rest_permission`) |
| Provider handling | Core registry picks a configured provider automatically | Explicit provider+model required → `provider-autoselect.php` picks the first configured one |
| You get for free later | Nothing more — you own every next feature (memory, budgets, approvals…) | Memory with provenance, iteration budgets, approvals, workflows, channels (Telegram/Slack), run control |
| Cited sources | Structured: the ability records searched docs, the endpoint returns `sources[]`, the widget renders links | Prompt-based: the agent is instructed to append page titles/URLs to its reply |

## Which approach is better?

Both demos were built and verified end-to-end against a real provider
(Anthropic, on WordPress Studio). Verdict from that experience:

**For a docs chatbot today, direct-to-core wins, and it isn't close.**
Core's APIs turned out to be genuinely well-designed for this use case:
`using_abilities()` + `WP_AI_Client_Ability_Function_Resolver` reduce the
whole agent loop to ~40 readable lines, nothing in the critical path is
pre-release, and every problem hit during development was fixable locally
the same day (a rejected `temperature` parameter, thinking-by-default models
— one-line fixes we owned).

**The Agents API earns its place when the chatbot is the first step toward
something bigger.** Its "almost declarative" promise did not survive first
contact with a real provider: three v0.x seams (the `wp_agents_api_init`
timing gap, raw ability names rejected as provider tool names, and the
dormant conversation store) meant this demo ships a ~150-line custom runtime
— more code than demo 1's entire loop. To the substrate's credit, an
extension point existed for every problem: the architecture held, the
defaults didn't. What you get in exchange is real: server-side sessions you
didn't write (demo 1 resends the full history every turn — payload and token
cost grow with the conversation), structured run outcomes that make failures
pleasant to debug, and a roadmap you'd otherwise reinvent badly — memory
with provenance, budgets, approvals, external channels, workflows.

**Decision rule:** if the requirement is "answer questions about my docs,"
build on core. Reach for the Agents API when you can already name the
*second* feature — "…and remember returning visitors," "…and escalate to
Slack," "…and take actions with approval."

**Cross-cutting finding:** the sharpest failures in *both* stacks came from
the provider-plugin layer (thinking-block signatures, parameter rejections),
not from either architecture. The WordPress AI stack currently rests on a
provider layer younger than everything above it.

## Live demo (WordPress Playground)

Try either demo in the browser — no install, disposable WordPress 7.0:

- **Core AI Client demo:**
  [`playground.wordpress.net/?blueprint-url=…/blueprints/demo-ai-client.json`](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/juanma-wp/wp70-docs-chatbot-demos/main/blueprints/demo-ai-client.json)
- **Agents API demo:**
  [`playground.wordpress.net/?blueprint-url=…/blueprints/demo-agents-api.json`](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/juanma-wp/wp70-docs-chatbot-demos/main/blueprints/demo-agents-api.json)

Each blueprint installs the plugin (plus the Agents API substrate for demo 2),
seeds the Acme Notes docs, and logs you in as admin. **One manual step
remains:** add your own AI provider API key in wp-admin (WP 7.0's AI
settings) — the demos are provider-agnostic and blueprints can't ship
credentials. Then click the 💬 button on the front end.

Caveat: in the browser, Playground routes outbound HTTP through its CORS
proxy; if calls to your AI provider are blocked there, run the same
blueprint locally instead:

```bash
npx @wp-playground/cli@latest run-blueprint --blueprint=blueprints/demo-ai-client.json
```

## Shared setup

Both demos target **WordPress 7.0+** (current stable 7.0.1) and are
**provider-agnostic**: configure any AI provider API key in WP 7.0 core's AI
settings and they use it.

### WordPress Studio

1. Create a Studio site on the latest WordPress.
2. Symlink a demo into the site (see each demo's `readme.md`).
3. Seed content to chat over, from the Studio CLI tab:
   `wp eval-file /path/to/wp70-docs-chatbot-demos/sample-docs/seed-docs.php`
   (creates a fictional “Acme Notes” docs section — 7 pages).
4. Configure a provider API key in wp-admin.
5. Log in and use the 💬 widget on the front end.

Note: Studio runs on Playground/php-wasm — if outbound HTTPS calls to the AI
provider fail there, use the wp-env fallback below.

### wp-env fallback

Each demo ships a `.wp-env.json` pinned to WP 7.0.1 — run
`npx @wordpress/env start` inside the demo folder. Demo 2's config also pulls
the Agents API release zip automatically.

## Automated smoke test (no API key needed)

Everything short of the actual AI call is covered by `smoke-tests.php`
(ability registration, seeded-docs search, agent registration, widget
rendering for a logged-in user, REST permission gates, and that both chat
pipelines fail exactly at the missing-provider stage). Run it on a disposable
WP 7.0 via Playground:

```bash
npx @wp-playground/cli@latest run-blueprint \
  --mount=./demo-ai-client-chatbot:/wordpress/wp-content/plugins/docs-chatbot-ai-client \
  --mount=./demo-agents-api-chatbot:/wordpress/wp-content/plugins/docs-chatbot-agents-api \
  --mount=./sample-docs/seed-docs.php:/wordpress/seed-docs.php \
  --mount=./smoke-tests.php:/wordpress/smoke-tests.php \
  --mount=/tmp/smoke-out:/wordpress/smoke-out \
  --blueprint=./verify-blueprint.json && cat /tmp/smoke-out/results.txt
```

Exit code 0 + `11 passed, 0 failed` in `/tmp/smoke-out/results.txt`.

## Manual test checklist (needs a provider API key)

- [ ] Demo 1: ask *“How do I show 10 notes with a shortcode?”* → reply mentions
      `[acme_notes count="10"]` and lists “Acme Notes shortcodes” as a source link.
- [ ] Demo 1: ask something not in the docs (*“How do I fly to the moon?”*) →
      the assistant says the docs don't cover it.
- [ ] Demo 1: log out (without the anonymous filter) → widget is not rendered;
      direct `POST /wp-json/docs-chatbot/v1/chat` returns 401/403.
- [ ] Demo 2: same shortcode question works; reply ends with the doc page URL.
- [ ] Demo 2: follow up with *“and filtered by tag?”* → answer stays in the
      shortcode context (server-side session; watch `session_id` reuse in the
      network tab).
- [ ] Demo 2: deactivate Agents API → admin notice appears, widget disappears,
      no fatals.
