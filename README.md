# recettIA

> Paste a recipe. Get the real food cost, the 14 EU allergens and a QR menu, with every number computed by code, not by the model.

`recettIA` is a web app for chefs, small-restaurant managers, caterers and food trucks. The chef types a recipe in plain text. A language model extracts the ingredients, quantities and allergens as strict JSON. From there, everything is ordinary application code: Laravel validates the JSON, links each ingredient to the restaurant's supplier price list, computes the food cost per portion, applies the target margin, and publishes a technical sheet and a public QR menu that diners can filter by allergen.

It is **not** a chat wrapper. There is no conversation and no free-form answer shown to the user. The model proposes, the code decides: a model response that does not pass validation is rejected, an ingredient the code cannot match to a price is flagged for the chef to link by hand and never guessed, and no dish reaches the QR menu until the chef has confirmed its allergens.

---

## Status

🚧 **Skeleton in place.** Course week S2 (10 Nov 2026), heading towards review 1 on 24 Nov 2026. The repository contains the official Laravel Vue starter kit (Laravel, Inertia, Vue 3, Fortify authentication, Pest) and a CI workflow ([`.github/workflows/tests.yml`](.github/workflows/tests.yml)). The first AI feature is wired: a logged-in user can paste a recipe on `/recipes/analyze` and get its ingredients, quantities and allergens from OpenRouter (through `laravel/ai`), validated server-side, with every call logged in `ai_call_logs` with its billed cost. Admins see these costs on `/admin/ai-usage`; per-user monthly quotas and a global budget guard are checked before each call (O4). After login, `/dashboard` shows each user their remaining analyses. There is no business entity yet (`Dish`, `Ingredient`…), so nothing is priced or saved. Every feature below is **Planned** unless stated otherwise.

School project 2 of the *Projet d'intégration de développement* course (5IDEV, Ifosup Wavre, 2026-2027): [course page](https://cours.tsix.be/cours/projet-dintegration-de-developpement/projet-2).

---

## Why not just ask ChatGPT?

A chef can paste a recipe into any chatbot and get a list of allergens back. What recettIA adds:

- **A strict JSON contract.** The model must return a fixed schema (ingredients, quantities, units, allergen codes). Anything else is rejected by the server, not shown to the user.
- **Real food cost, linked to your prices.** Quantities are matched to the restaurant's own supplier price list. The cost per portion, margin and selling price are computed in PHP, not estimated by the model.
- **A QR menu that never calls the AI.** Once a dish is validated (its allergens confirmed by the chef), the public menu and its allergen filter are plain database reads. Diners can use it a million times at zero AI cost.
- **Allergens from a closed list.** Only the 14 allergens of EU Regulation 1169/2011 are accepted, and the chef must confirm them before publication.
- **Metered and capped.** Every model call is logged with tokens, cost and duration. Each account has a quota tied to its tier, enforced before the call is made.

---

## The core AI feature (O1)

One sentence: the chef enters a free-text recipe (**X**); the model returns its ingredients, raw quantities and the mandatory allergens as strict JSON (**Y**); Laravel validates the JSON and shows the result; when the chef clicks "Save as draft", it stores a draft `Dish` with its `RecipeItem` rows, links each ingredient to the supplier price list and computes the real food cost and target margin; once the chef has confirmed the allergens and validated the dish, it serves a technical sheet and a QR menu filterable by allergen without ever calling the model again (**Z**).

| Step | Who | What |
|---|---|---|
| X | Chef | Free-text recipe, any format, French or English |
| Y | Model (via OpenRouter, called by Laravel only) | Strict JSON: ingredients, quantities, units, allergen codes |
| Z | Laravel, then the chef | Validation → result shown → "Save as draft" → `Dish` / `RecipeItem` rows, price matching, cost and margin → chef confirms allergens, dish validated → menus, technical sheet and QR menu (0 AI calls) |

What the model does **not** do: setting prices (it only copies the ones written on a supplier invoice, see [Price list from a supplier invoice](#price-list-from-a-supplier-invoice)), margin and break-even maths, organising the menu into sections, stock management, or rendering the client-facing menu.

```mermaid
sequenceDiagram
    actor Chef
    participant UI as Vue 3 / Inertia
    participant App as Laravel
    participant OR as OpenRouter
    participant DB as PostgreSQL
    actor Diner

    Chef->>UI: paste recipe text
    UI->>App: POST analyse request
    App->>App: auth, policy, quota check
    App->>OR: chat completion, JSON schema enforced
    OR-->>App: JSON body + usage tokens and cost
    App->>DB: insert ai_call_logs row
    App->>App: validate JSON against schema and business rules
    alt valid
        App-->>UI: result shown, labelled "generated by AI", nothing stored yet
        Chef->>UI: click "Save as draft"
        UI->>App: POST save draft
        App->>DB: draft Dish + RecipeItems, prices matched, allergens unconfirmed
        App-->>UI: draft in "My recipes", unmatched ingredients flagged
        Chef->>UI: correct lines, link missing prices, confirm allergens
        UI->>App: validate dish
        App->>DB: allergens confirmed, dish validated
        Chef->>UI: add validated dishes to a menu, make it public
        UI->>App: publish menu
        App->>DB: menu public
    else invalid or provider error
        App-->>UI: clear error, recipe text preserved
    end
    Diner->>App: scan QR code
    App->>DB: read the public menu and its validated dishes
    App-->>Diner: menu filterable by allergen, no AI call
```

### From analysis to menu: the "My recipes" area

Nothing is saved by the analysis itself. The chef decides what to keep with a **"Save as draft"** button on the result. Everything the chef keeps lives in a **"My recipes"** area (*Mes recettes* in the interface), with three sub-sections:

| Sub-section | Interface name | What it holds |
|---|---|---|
| Drafts | *Brouillons* | Dishes saved from an analysis (or entered by hand) that the chef is still correcting. Not visible to diners. |
| Validated recipes | *Recettes validées* | Dishes whose allergens the chef has confirmed. Only these can be added to a menu. |
| Menus | *Menus* | Menus made of several validated recipes, grouped into sections. A public menu gets a QR code. |

The steps in between:

1. **Analyse.** The chef pastes a recipe; the result (ingredients, quantities, allergens) is shown with the "generated by AI" label. Leaving the page without saving keeps nothing.
2. **Save as draft.** The draft dish is stored with its recipe lines, and each ingredient is matched against the price list. Unmatched ingredients are flagged `needs_price`.
3. **Correct the draft.** The chef can fix the name, portions, lines (add, edit, remove) and waste percentages, add or remove allergens, and link a line to a price of their list on [the dish sheet](#the-dish-sheet). The cost is recomputed in code after each change; if a price is missing, it is shown as incomplete.
4. **Validate.** The chef confirms the allergens; the dish moves to *Recettes validées*. Missing prices do not block validation.
5. **Build a menu.** The chef picks validated recipes, arranges them in sections and makes the menu public. Diners reach it through its QR code.

If the chef later changes the ingredients of a validated dish, its allergen confirmation is reset and it goes back to *Brouillons*; it disappears from public menus until it is validated again (BR04).

### Example (Y)

Input text (X):

```text
Risotto aux crevettes pour 4 personnes : 320 g de riz arborio, 400 g de crevettes
décortiquées, 2 gousses d'ail, 60 g de beurre, 15 cl de vin blanc sec, 80 g de parmesan.
```

Expected model output (Y), before any server-side processing:

```json
{
  "schema_version": 1,
  "dish": {
    "name": "Risotto aux crevettes",
    "portions": 4
  },
  "ingredients": [
    { "name": "riz arborio", "quantity": 320, "unit": "g" },
    { "name": "crevettes décortiquées", "quantity": 400, "unit": "g" },
    { "name": "ail", "quantity": 2, "unit": "piece", "note": "gousses" },
    { "name": "beurre", "quantity": 60, "unit": "g" },
    { "name": "vin blanc sec", "quantity": 150, "unit": "ml" },
    { "name": "parmesan", "quantity": 80, "unit": "g" }
  ],
  "allergens": [
    { "code": "crustaceans", "source_ingredients": ["crevettes décortiquées"] },
    { "code": "milk", "source_ingredients": ["beurre", "parmesan"] },
    { "code": "sulphites", "source_ingredients": ["vin blanc sec"] }
  ]
}
```

For a recipe, the model never returns prices, costs or margins: those fields do not exist in this schema. Reading a supplier invoice is a separate call with its own schema (see [Price list from a supplier invoice](#price-list-from-a-supplier-invoice)).

---

## Features

### MVP Core — planned

**O1 · AI feature**
- [x] Free-text recipe input with a length limit (5,000 characters)
- [x] Server-side OpenRouter call returning strict JSON
- [x] JSON validation (schema + business rules) before anything is stored
- [x] "Save as draft" button on the analysis result (nothing is stored without it)
- [x] "My recipes" area: drafts, validated recipes and menus
- [x] Draft correction (`/recipes/{dish}/edit`), then validation once the chef has confirmed the allergens
- [x] Price list filled from a supplier invoice (pasted text, PDF or photo), confirmed by the chef before saving (see [Price list from a supplier invoice](#price-list-from-a-supplier-invoice))
- [x] Ingredient matching against the price list, unmatched ingredients flagged and linked by hand from the dish sheet
- [x] Food cost per portion, target margin, suggested selling price (see [The dish sheet](#the-dish-sheet))
- [x] Technical sheet per dish, printable from the browser (see [The dish sheet](#the-dish-sheet))
- [x] Public QR menu filterable by allergen, with no AI call

**O2 · Business data**
- [ ] `Dish`, `DishAllergen`, `Ingredient`, `RecipeItem`, `MenuSection`, `WeeklyMenu` with foreign keys
- [ ] Form Request validation on every write
- [ ] Demo seeders (restaurant, price list, dishes, weekly menu): price list and dishes are done by `DemoKitchenSeeder`, the weekly menu is still to do

**O3 · Accounts and access**
- [x] Registration, login, logout, password change in the settings (provided by the Laravel Vue starter kit, Fortify). Password reset by email is **switched off**: the app sends no email, a lost password is reset by hand on request (see `/legal`)
- [ ] Email verification: **intentionally disabled** because the app sends no email (`MAIL_MAILER=log`, on purpose). New accounts can use the app right away. Re-enabling takes two switches: `MustVerifyEmail` on `App\Models\User` and `Features::emailVerification()` in `config/fortify.php`.
- [x] Two roles, restaurateur and admin (see [Accounts and roles](#accounts-and-roles-o3))
- [ ] Policies: a user only sees their own (or their restaurant's) data
- [ ] Responsive layout usable on a phone

**O4 · Cost and quotas**
- [x] `ai_call_logs`: date, user, model, tokens in/out, cost, duration, success/failure
- [x] Admin dashboard: totals per day, outcome and model, 5 most expensive users (`/admin/ai-usage`)
- [x] Quota per user, checked before each call (see O6). Each user gets the AI calls of their tier per calendar month (UTC), recipes and invoices together, unless `php artisan user:set-quota` sets another limit; admins are exempt. A global guard also blocks every call, admins included, once the recorded spend reaches `AI_BUDGET_USD`.

**O5 · AI failure handling**
- [x] Simulated AI provider with scenarios (success, timeout, provider down, credit exhausted, invalid JSON, no ingredients, rate limited); simulated calls are logged with `is_fake`, cost nothing and use no quota or budget ([D-004](docs/decisions/D-004-fournisseur-ia-simule.md))
- [x] Admin setting to switch real / simulated and force a scenario at runtime (`/admin/ai-provider`), with a "Mode démonstration" notice on the recipe and invoice pages; one setting covers both features
- [x] Clear French message per outcome, recipe text kept in the form, non-AI features still reachable

**O6 · Offer**
- [x] Public landing page
- [x] Two tiers, Free (20 AI calls per month) and Pro (200), with an indicative price derived from observed costs ([D-005](docs/decisions/D-005-offres-et-prix.md)), on the public page `/tarifs`. Nothing is sold: no order, no payment.
- [x] Admin switches a user's tier manually (`/admin/users`, or `php artisan user:set-tier <email> <free|pro>`)

**O7 · Legal and transparency**
- [x] Legal notice, privacy policy and AI transparency on one public page, `/legal` (route `legal`), linked from every page; checklist in [`docs/fiche-legale.md`](docs/fiche-legale.md)
- [x] "Généré par IA" label and a `data-ai-generated="true"` marker on the analysis result
- [x] Account and data deletion by the user (Settings > Profile), in one transaction, covered by `tests/Feature/AccountDeletionTest.php` and, on PostgreSQL, `AccountDeletionPostgresTest.php`

### Planned (supplementary, none promised)

To be chosen later. One well-integrated extra is preferred over several rushed ones. Candidates only: price history per ingredient, PDF export of technical sheets, deterministic allergen keyword cross-check, multilingual QR menu.

---

## Architecture

```mermaid
flowchart LR
    subgraph Client["Browser"]
        VUE["Vue 3 pages via Inertia"]
        QR["Public QR menu page"]
    end
    subgraph Server["Laravel on Hetzner"]
        CTRL["Controllers + Form Requests"]
        POL["Policies + quota guard"]
        AI["RecipeAnalyzer service"]
        FAKE["Agent fake (tests); simulated provider with scenarios (O5)"]
        ORC["RecipeAnalysisAgent (laravel/ai)"]
        VAL["JSON validator"]
        COST["Food cost service"]
        LOG["AI call logger"]
        QUEUE["Queue, optional"]
    end
    DB[("PostgreSQL 16")]
    OR["OpenRouter API"]

    VUE --> CTRL
    QR --> CTRL
    CTRL --> POL
    POL --> AI
    AI --> FAKE
    AI --> ORC
    ORC --> OR
    AI --> LOG
    AI --> VAL
    VAL --> COST
    COST --> DB
    LOG --> DB
    CTRL --> DB
    AI -.-> QUEUE
```

The browser never talks to OpenRouter. The API key lives only in the server environment. Model calls go through the official Laravel AI SDK (`laravel/ai`), with OpenRouter as the default provider ([D-001](docs/decisions/D-001-laravel-ai-openrouter.md)). Tests replace the agent with `RecipeAnalysisAgent::fake()` and never reach OpenRouter. For live demos an admin can switch to a simulated provider (`FakeRecipeModel`), which replaces only the model call for recipes and invoices alike (`FakeInvoiceModel`) (O5, [D-004](docs/decisions/D-004-fournisseur-ia-simule.md)).

### Trust boundary

Model output is treated as **untrusted user input**, exactly like a form submission. It is parsed, schema-validated and checked against business rules before it touches a model or the database. It is never rendered as HTML and never executed.

### Validation pipeline

1. Decode JSON. Failure → "unusable response" (O5).
2. Validate against the versioned JSON schema (required keys, types, `schema_version`).
3. Apply the rules in [Business rules & validation](#business-rules--validation): positive quantities, allowed units, allergen codes from the closed list.
4. Normalise units (`kg` → `g`, `cl`/`l` → `ml`).
5. Show the result on the analysis page, labelled "generated by AI". Nothing is stored at this point.
6. When the chef clicks **"Save as draft"**: match ingredients to the price list (below) and store a **draft** `Dish` with `RecipeItem` rows and unconfirmed allergens, inside one transaction.

### Price list from a supplier invoice

The chef fills the price list on `/invoices/analyze` ("Ajouter des prix") from a supplier invoice or price list: pasted text (up to 8,000 characters), or a PDF, JPG or PNG file (up to 5 MB, or less if the server's upload limit is lower). The model extracts the purchase lines (name, pack quantity, unit, price), the supplier and the date as strict JSON, and Laravel validates them (`InvoiceValidator`).

- **Checked by code (BR07).** With pasted text, a line is dropped with a warning if its text is not in what the chef pasted, or if its price is not a number of that text. With a file there is nothing to compare with: the price is only checked against the line text returned by the model, and the chef is asked to compare with the document.
- **Confirmed by the chef.** Nothing is saved before the chef has reviewed, corrected and ticked the lines. A line with the name of an existing price (case and extra spaces ignored) updates it, otherwise it creates one, in the chef's own list only.
- **Not kept.** The file is never stored. The extracted lines stay in the session for the next page only, and only the confirmed prices are saved.
- **Metered.** The call is logged and counts toward the quota like a recipe analysis (O4).

There is no CSV import, and no screen to type or delete a single price.

### Ingredient matching against the price list

Matching is deterministic and done in PHP: a recipe line is linked to the price with the same name in the chef's own list, ignoring case and surrounding spaces. Nothing else is tried: accents count ("creme" does not find "crème"), and there are no aliases and no fuzzy suggestions. A line with no match is flagged `needs_price`, the dish shows an incomplete cost, and the chef can link a price by hand on [the dish sheet](#the-dish-sheet). A price is **never** guessed, and the model takes no part in this step.

### QR menu = zero AI calls

The public menu reads only a public menu, its sections and the validated dishes in them, with their confirmed allergen codes. Filtering by allergen is a query (or a client-side filter on already loaded data). There is no code path from the QR menu to any AI agent.

The public page is `GET /m/{qr_token}` (`PublicMenuController`, Blade view `resources/views/menus/public.blade.php`). It runs without the `web` middleware group: no session, no cookie, no CSRF token, no script. A private or unknown menu answers 404. The allergen filter is a plain GET form (`?sans[]=gluten`), applied in PHP to rows already read.

### Cost metering from the `usage` field

Each OpenRouter response carries a `usage` object (prompt tokens, completion tokens and cost). The logger stores these values as returned, with the model name, duration and outcome. If a response has no cost, it is computed from token counts × the configured per-token price and flagged as computed. Failed calls are logged too.

### Food cost formulas (computed in code)

```text
gross_qty        = net_qty / (1 - waste_pct / 100)
item_cost        = gross_qty in the price unit / ingredient.purchase_quantity × ingredient.price
cost_per_portion = Σ item_cost / dish.portions
selling_price    = cost_per_portion / (1 - target_margin / 100)
food_cost_ratio  = cost_per_portion / selling_price
```

`waste_pct` is a percentage, from 0 to below 100 (BR06). `target_margin` is a percentage too (70 means 70 %), as confirmed by stage 1, which created the column. A price is for one pack: `price` euros for `purchase_quantity` of `unit` (for example 2.19 for 250 g). Units convert within mass (g, kg) and volume (ml, cl, l) only; grams are never converted to millilitres. A line without a price, or measured in another kind of unit than its price, makes the cost incomplete and no selling price is suggested (BR13). The formulas live in `app/Services/FoodCost/FoodCostCalculator.php`, with unit tests in `tests/Unit/FoodCost/`.

### The dish sheet

`GET /recipes/{dish}` (route `recipes.show`, link "Fiche et coût" in "Mes recettes") shows one dish from the first draft on, to its owner only (403 otherwise, BR01). It lists each line with its net and gross quantity, waste, linked price and cost, then the known total, the cost per portion, the advised selling price and the food cost ratio. Every amount comes from `FoodCostCalculator`: the page only formats texts, and the model is never called (BR08).

- **Incomplete cost.** A line without a price, or in another kind of unit than its price, is flagged. The totals then cover the known lines only, the cost per portion is labelled partial, and no selling price is advised (BR13). With no priced line at all, the totals show a dash instead of "0,00 €".
- **Target margin.** The chef types a percentage (`PUT recipes/{dish}/margin`; a comma is accepted, from 0 to 99.99, empty removes it). It is stored in `dishes.target_margin`, which already existed: the chef does not type a selling price, the code computes the advised one. Changing the margin does not send a validated dish back to draft (BR04 is about ingredients and allergens).
- **Linking a line by hand.** Recipe lines are linked to the price list by exact name when a draft is saved, so "cream" does not find "crème". On the sheet the chef picks a price from the own list for a line (`PUT recipes/{dish}/lines/{recipeItem}/price`), changes it, or unlinks it. The price and the dish must belong to the chef, and a price is not an allergen, so a validated dish stays validated. The link survives a later save from the edit page as long as the line name does not change.
- **Draft banner.** A draft shows "allergens not confirmed", and this banner is printed too.
- **Printing.** The "Imprimer la fiche" button calls the browser's print dialog (Save as PDF works too). On paper only the sheet remains, in dark text on white even when the screen is in dark mode.

For a demonstration from an empty database, `php artisan db:seed --class=DemoKitchenSeeder` creates a demo chef (`demo-chef@example.test`, password: see `AiUsageDemoSeeder::PASSWORD`), a price list of 12 ingredients and four dishes in different states: complete and validated, a draft with two lines to link by hand, a unit mismatch, and a complete draft. Running it again resets the demo chef's dishes and ingredients and nothing else. It refuses to run in production.

---

## Tech stack

| Layer | Technology |
|---|---|
| Backend | Laravel 13, PHP 8.4 |
| Authentication | Laravel Fortify (from the starter kit) |
| Bridge | Inertia.js 3 |
| Frontend | Vue 3 (Composition API), TypeScript |
| Build | Vite+ (`vp` CLI, Vite-compatible toolchain from the starter kit) |
| Styling | Tailwind CSS 4 |
| Database | PostgreSQL 16 *(proposed default)* |
| AI SDK | Laravel AI SDK (`laravel/ai`) |
| AI gateway | OpenRouter, called from Laravel only |
| Model | `openai/gpt-6-luna` by default (`OPENROUTER_MODEL`), see [D-001](docs/decisions/D-001-laravel-ai-openrouter.md) |
| QR code generation | `bacon/bacon-qr-code` (SVG drawn on the server; already used by Fortify for two-factor codes) |
| Tests | Pest 5; `Agent::fake()` for model calls; simulated provider scenarios (O5) |
| Lint / format / types | Laravel Pint, Larastan, `vp check` (lint + format), vue-tsc |
| CI | GitHub Actions |
| Hosting | Hetzner |

Model choice: the two models recommended by the course, GPT-6 Luna and DeepSeek V4.1 Flash, were compared on real calls. Both found the right allergens on a simple recipe. On a recipe with hidden allergens, DeepSeek used up the 3,000-token output cap on reasoning and its answer was rejected, at about 4 times Luna's cost. Measured figures are in D-001. A proper test set of recipes with expected allergens is still to be built.

---

## Planned relational schema (planned, not yet implemented)

The six business entities are `Dish`, `DishAllergen`, `Ingredient`, `RecipeItem`, `MenuSection` and `WeeklyMenu`. `DishAllergen` stores each allergen of a dish with the ingredients it comes from, in the same shape the analysis already returns (`code`, `source_ingredients`), so the chef sees why an allergen is there before confirming it. Users, tiers, AI call logs and the `restaurants` tenant are supporting tables, not counted as business entities. `restaurants` is **proposed** as the group that scopes access (O3); without it, rows are scoped to `user_id`.

```mermaid
erDiagram
    RESTAURANTS ||--o{ USERS : employs
    TIERS ||--o{ RESTAURANTS : grants
    RESTAURANTS ||--o{ INGREDIENTS : owns
    RESTAURANTS ||--o{ DISHES : owns
    RESTAURANTS ||--o{ WEEKLY_MENUS : owns
    DISHES ||--|{ RECIPE_ITEMS : contains
    DISHES ||--o{ DISH_ALLERGENS : declares
    INGREDIENTS ||--o{ RECIPE_ITEMS : "used in"
    WEEKLY_MENUS ||--|{ MENU_SECTIONS : has
    MENU_SECTIONS ||--o{ MENU_SECTION_DISH : lists
    DISHES ||--o{ MENU_SECTION_DISH : "appears in"
    USERS ||--o{ AI_CALL_LOGS : triggers
    DISHES ||--o{ AI_CALL_LOGS : "analysed by"

    RESTAURANTS {
        bigint id PK
        string name
        bigint tier_id FK
        string qr_token UK
    }
    USERS {
        bigint id PK
        bigint restaurant_id FK
        string name
        string email UK
        boolean is_admin
    }
    TIERS {
        bigint id PK
        string name "free or pro"
        int monthly_ai_quota
        decimal price_eur
    }
    INGREDIENTS {
        bigint id PK
        bigint restaurant_id FK
        string name
        string aliases
        string purchase_unit "g ml piece"
        decimal unit_price
        string supplier
    }
    DISHES {
        bigint id PK
        bigint restaurant_id FK
        string name
        text recipe_text
        int portions
        decimal target_margin
        timestamp allergens_confirmed_at
        boolean ai_generated
        string status "draft or validated"
    }
    RECIPE_ITEMS {
        bigint id PK
        bigint dish_id FK
        bigint ingredient_id FK "nullable while unmatched"
        string raw_name
        decimal quantity
        string unit
        decimal waste_pct
        boolean needs_price
    }
    DISH_ALLERGENS {
        bigint id PK
        bigint dish_id FK
        string allergen_code "one of the 14, unique per dish"
        jsonb source_ingredients
    }
    WEEKLY_MENUS {
        bigint id PK
        bigint restaurant_id FK
        date week_start
        boolean is_public
    }
    MENU_SECTIONS {
        bigint id PK
        bigint weekly_menu_id FK
        string name
        int position
    }
    MENU_SECTION_DISH {
        bigint menu_section_id FK
        bigint dish_id FK
        int position
    }
    AI_CALL_LOGS {
        bigint id PK
        bigint user_id FK "nullable after account deletion"
        bigint dish_id FK
        string model
        int tokens_in
        int tokens_out
        decimal cost_usd
        int duration_ms
        string outcome
        timestamp created_at
    }
```

Foreign keys use `restrict` where deleting a parent would silently change a cost (an ingredient used in a recipe) and `cascade` where the child has no meaning alone (recipe items of a deleted dish).

---

## Business rules & validation

| ID | Rule |
|---|---|
| BR01 | Every business row belongs to one owner (restaurant, or user if no tenant); policies enforce it server-side on every read and write |
| BR02 | Allergens come only from the closed list of the 14 EU allergens: cereals with gluten, crustaceans, eggs, fish, peanuts, soybeans, milk, nuts, celery, mustard, sesame, sulphites, lupin, molluscs |
| BR03 | The chef must confirm AI-detected allergens before a dish can be validated; only validated dishes can be added to a menu |
| BR04 | Changing a validated dish's ingredients resets allergen confirmation, sends it back to drafts and hides it from public menus until it is validated again |
| BR05 | Quantities and portions are > 0 |
| BR06 | Waste percentage is ≥ 0 and < 100 |
| BR07 | An ingredient unknown to the price list is flagged (`needs_price`) for the chef to link by hand, never guessed |
| BR08 | Margin, selling price and break-even are computed in code only, never by the model |
| BR09 | An ingredient used in a recipe cannot be deleted |
| BR10 | A model call is refused before reaching the provider when the quota is exhausted |
| BR11 | Every model output shown to the user carries a "generated by AI" label |
| BR12 | An analysis result is stored only when the chef clicks "Save as draft" |
| BR13 | A missing price does not block validation; the dish shows an incomplete cost until every price is known |

| JSON validation rule | Severity |
|---|---|
| Response is not valid JSON | **error** |
| Missing required key or wrong type | **error** |
| `schema_version` not supported | **error** |
| Empty `ingredients` list | **error** |
| Quantity ≤ 0 or not numeric | **error** |
| Unit not in `g`, `kg`, `ml`, `cl`, `l`, `piece` | **error** |
| Allergen code not in the closed list of 14 | **error** |
| `portions` missing | warning (chef is asked) |
| Allergen `source_ingredients` not found in `ingredients` | warning |
| Ingredient not matched to the price list | warning (`needs_price`) |
| Unknown extra keys | warning (ignored) |

Errors reject the whole response and trigger the "unusable response" path (O5). Warnings are shown on the review screen and never block saving a draft.

---

## Accounts and roles (O3)

There are two roles, and no roles table: what the app does needs no more, and it stays easy to explain.

| Role | Who | Can open | Cannot |
|---|---|---|---|
| Restaurateur | Every registered user | Dashboard, recipe analysis, settings; later their own drafts, recipes and menus | The admin cost dashboard; other users' data |
| Admin | A user with `is_admin = true` | Everything a restaurateur can, plus the AI cost dashboard (`/admin/ai-usage`) and the users page (`/admin/users`) | — |

- **How the role is checked.** The `viewAiUsage` gate (`AppServiceProvider`) lets only admins through; the admin routes use `can:viewAiUsage`. A guest is sent to the login page.
- **Quota.** A restaurateur has the monthly quota of their tier, unless `user:set-quota` sets another limit; an admin has none. The global budget guard still applies to admins (D-003).
- **Who becomes admin.** `is_admin` is not mass assignable, so no form can set it. Only someone with access to the server can change it: `php artisan user:make-admin <email>` (`--revoke` removes it). `php artisan user:set-quota` is also a server-side command.
- **Tests.** `tests/Feature/RolesTest.php` shows what a guest, a restaurateur and an admin can open; `tests/Feature/Admin/` covers the admin pages and commands.

---

## AI failure handling (O5)

Every case is reproducible without spending credit: an admin opens `/admin/ai-provider` (sidebar entry "Admin"), chooses "Simulé" and a scenario. The setting is saved in the `app_settings` table and applies to the next recipe or invoice analysis, without editing the server `.env`; `AI_PROVIDER` / `AI_FAKE_SCENARIO` are only the fallback, and anything but `AI_PROVIDER=fake` means real. The simulated provider replaces only the model call: validation, outcome mapping, logging and messages run for real. Simulated calls are logged with `is_fake = true`, zero cost and tokens, never use quota and never count toward the budget or spending figures, and the budget guard is skipped for them (the per-user quota check still runs); the cost dashboard counts them apart with a "Simulé" badge. While the simulated mode is on, the recipe page shows "Mode démonstration : résultat simulé, ne pas utiliser pour de vrais allergènes" and the invoice page the same notice with "de vrais prix". A simulated invoice is never read nor sent: the file is only validated, then a canned invoice is returned (names ending with "(simulé)"). The messages below are those of the recipe page; the invoice page has its own wording for the same outcomes (`no_ingredients` means no purchase line found). See [D-004](docs/decisions/D-004-fournisseur-ia-simule.md).

| Case | How to trigger | What the user sees | What is preserved |
|---|---|---|---|
| Timeout | Scenario `timeout` | "The analysis took too long. Your text is kept; try again or enter the ingredients manually." | Recipe text, existing drafts, quota not consumed |
| Provider down | Scenario `provider_down` (connection error) | "The AI service is unavailable right now. Everything else still works." | Recipe text, existing drafts, quota not consumed |
| Credit exhausted | Scenario `credit_exhausted` (HTTP 402) | Same message as provider down; admin sees an alert on the dashboard | Recipe text, existing drafts, quota not consumed |
| Unusable response | Scenario `invalid_json` | "The AI answer could not be used. Try again or enter the ingredients manually." | Recipe text, existing drafts, quota not consumed |
| No ingredients | Scenario `no_ingredients` | "No ingredient found in this text. Paste the full recipe, with its ingredients and quantities." | Recipe text; the call counts as an analysis |
| Rate limited / overloaded | Scenario `rate_limited` (real: HTTP 429, or 502/503/504 overload) | "The AI service is receiving too many requests right now. Try again in a minute." | Recipe text, quota not consumed |
| User quota reached | `php artisan user:set-quota <email> 0` | "You have used all analyses for this month." with the tier info | Recipe text; no call is made |

In every case: no stack trace, the price list, dishes, menus and QR menu stay reachable, and the failed call is logged with its outcome.

---

## Cost, quotas & pricing (O4, O6)

First measurements with GPT-6 Luna (billed cost reported by OpenRouter): **about $0.00015** for a short recipe (6 ingredients, 736 tokens) and **about $0.0006** for a 13-ingredient recipe (about 1,900 tokens, reasoning included). These are single calls, to be replaced by the averages observed in the cost dashboard.

| Item | Source / formula | Value |
|---|---|---|
| Average observed cost per call | mean of the 4 measures of D-005 | $0.0010375 |
| Free tier: AI calls per month | `AI_QUOTA_MONTHLY` | 20 |
| Free tier: worst-case AI cost per user per month (absorbed) | 20 × $0.002 | $0.04 |
| Pro tier: AI calls per month | `AI_QUOTA_MONTHLY_PRO` | 200 |
| Pro tier: worst-case AI cost per user per month | 200 × $0.002 | $0.40 |
| Pro tier: indicative monthly price | (AI cost in € + share of fixed costs) / (1 − 70 % margin), rounded up to the next 0.50 € | 3.50 € |
| Resulting margin | (price − cost per user) / price | 72.6 % |

The formula, its assumptions and each step are in [D-005](docs/decisions/D-005-offres-et-prix.md). `App\Services\Pricing\TierPricing` computes them for `/tarifs`, and `PricingConsistencyTest` fails if the page, D-005 and this table disagree. The measures are to be refreshed from the production cost dashboard ("Par fonction").

The development and test budget is the course's OpenRouter key, capped at **$0.50** with no refill and shared by every developer machine and production. When it is used up, OpenRouter refuses calls and the app shows "AI service unavailable"; it cannot overspend. Monthly quotas limit each account, and the budget guard blocks calls at the configured cap; their limits are listed in [D-003](docs/decisions/D-003-quotas-et-budget-ia.md). Automated tests use the fake provider only. There is no payment integration; an admin changes a tier manually.

---

## Security, privacy & legal (O7)

- **Prompt injection.** Recipe text is passed as data inside a fixed prompt. The model has no tools, no database access and no ability to trigger actions. Its output is constrained to a JSON schema and validated server-side. The worst outcome of a malicious recipe is a rejected or wrong extraction, which the chef reviews before validating the dish.
- **Data sent to OpenRouter.** Only the recipe text and the fixed prompt. No name, email, user ID or restaurant data. Purpose: ingredient and allergen extraction. Recipients: OpenRouter and the model provider it routes to. Retention: according to OpenRouter's and the provider's policies.
- **Stored recipe text.** After a successful analysis, the pasted text and the validated result stay in the session (`pending_draft`) until the chef clicks "Save as draft" or the session expires (2 hours idle). The draft stores the text with the dish (`dishes.recipe_text`); it is deleted with the account (foreign-key cascade). The AI call log never holds it. The privacy page says so (issue #16).
- **Provider routing (planned).** Request option `provider: { zdr: true, data_collection: "deny" }` to restrict routing to zero-data-retention endpoints that do not train on prompts. An EU-hosted provider option will be evaluated.
- **Transfers outside the EU.** OpenRouter, Inc. is a US company, so the recipe text leaves the EU. The privacy page refers to OpenRouter's own privacy policy, which cites standard contractual clauses, and its data processing agreement; the group has signed and negotiated nothing separately (open question in `docs/fiche-legale.md`, issue #19).
- **GDPR deletion.** A user can delete their account; dishes, recipe lines, allergens, ingredients, menus, passkeys and any pending password reset token go with it, in one transaction (`DeleteUserAccount`: the dishes first, then the user, with foreign-key cascades). If it fails, nothing is deleted and the user stays logged in. AI call logs are kept for cost totals with `user_id` set to null. There is no automatic purge of the call log.
- **AI transparency (AI Act art. 50).** `/legal#transparence-ia` names the provider and the model (read from `config/ai.php`), says the result can be wrong and that allergens must always be checked. The analysis screen links to it, and the result carries a "Généré par IA" label and a `data-ai-generated="true"` attribute (a minimal marker). The feature is single-shot analysis, not a chat, so there is no "you are talking to an AI" notice.
- **Sensitive data** *(planned)*. Users will be told not to enter personal or sensitive data in recipe text.
- **Secrets.** The OpenRouter key exists only in the server `.env`, never in the repository or the browser bundle.

---

## Architecture decisions

Decisions are recorded in [`docs/decisions/`](docs/decisions/), one file per decision, accepted by merging its pull request (see `AGENTS.md`). Written so far:

| Decision | Status |
|---|---|
| [D-001](docs/decisions/D-001-laravel-ai-openrouter.md): model calls through `laravel/ai`, OpenRouter, `openai/gpt-6-luna` by default | accepted |
| [D-003](docs/decisions/D-003-quotas-et-budget-ia.md): monthly quota per user and global budget guard, checked before each call | accepted |
| [D-004](docs/decisions/D-004-fournisseur-ia-simule.md): simulated AI provider, chosen at runtime by an admin | accepted |
| [D-005](docs/decisions/D-005-offres-et-prix.md): Free and Pro tiers, indicative price derived from observed costs | accepted |

Still to write (the former ADR list):

| Topic | Decision |
|---|---|
| Stack | Laravel + Vue 3 + Inertia.js: one deployable app, no separate API |
| Key | All model calls go through Laravel; the browser never sees the key |
| Contract | Strict, versioned JSON contract; model output is untrusted input |
| QR menu | QR menu and technical sheets never call the model |
| Database | PostgreSQL 16 as the database *(proposed)* |
| Quotas | Quota enforced server-side before each call, tied to the tier |

The former ADR 0007 (`AiClient` interface with a fake provider) is replaced by D-001: the SDK provides the agent class and its test fake.

---

## Installation

```bash
git clone https://github.com/buhovac/recettia.git
cd recettia
composer install
npm install

cp .env.example .env
php artisan key:generate
# Set DB_PASSWORD (and DB_USERNAME if needed) in .env, then start PostgreSQL 16.
# Optional: a local PostgreSQL 16 container (any other local PostgreSQL works too)
docker compose up -d
php artisan migrate

composer run dev
```

`composer run dev` starts the Laravel server, a queue worker and the Vite dev server together. On macOS and Linux it also starts the log viewer (Pail). Pail needs the PHP `pcntl` extension, which is not available on Windows. On Windows, follow the logs with `Get-Content storage\logs\laravel.log -Wait -Tail 20`.

Environment variables (names only, values in your local `.env`, never committed):

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=recettia
DB_USERNAME=recettia
DB_PASSWORD=

# AI, through OpenRouter (laravel/ai, see config/ai.php)
OPENROUTER_API_KEY=
OPENROUTER_MODEL=           # empty means openai/gpt-6-luna
AI_TIMEOUT_SECONDS=         # empty means 60
AI_BUDGET_USD=              # at this recorded spend, every AI call is blocked; empty means 0.50, 0 disables the guard
AI_QUOTA_MONTHLY=           # AI calls per Free user per month (UTC); empty means 20, 0 means none
AI_QUOTA_MONTHLY_PRO=       # same for a Pro user; empty means 200
AI_PROVIDER=real            # fallback for /admin/ai-provider: real | fake; empty or unknown means real
AI_FAKE_SCENARIO=           # used when fake: success | timeout | provider_down | credit_exhausted | invalid_json | no_ingredients | rate_limited
```

To check the AI setup with one real call (it costs real credit, about $0.0002), run `php artisan recipe:try`. It prints the outcome, tokens, billed cost and duration, and logs the call in `ai_call_logs`.

### Cost dashboard

Admins see what the model calls cost on `/admin/ai-usage`. To create the first admin, register an account, then run `php artisan user:make-admin <email>` (`--revoke` removes the role). The budget counts every call in this database. Because the key is shared, the remaining amount shown is an upper bound. For local screenshots, `php artisan db:seed --class=AiUsageDemoSeeder` adds a fake admin (login in the seeder's docblock), four fake users and 150 fake calls. Fake calls count in the local totals and budget, and the seeder refuses to run in production.

## Requirements

- PHP ≥ 8.4.1
- Node.js ^22.18 or ^24.11
- Composer 2
- PostgreSQL 16 (optional local container via `compose.yaml`; any other local PostgreSQL 16 works)

## Testing

```bash
php artisan test                                    # Pest (SQLite in memory, no PostgreSQL needed)
vendor/bin/pint --test                              # PHP code style
vendor/bin/phpstan analyse --memory-limit=1G        # Larastan, level 7
npm run check                                       # frontend lint + format check (Vite+)
npm run types:check                                 # vue-tsc
npm run build
```

Besides the starter kit's own tests (authentication, email verification, profile and security settings), the recipe analysis is covered: the validator of the model answer (unit tests), and the analysis page with a faked model (success, rejected answer, no ingredients, timeout, provider down, credit exhausted, input validation, call logging). The dashboard tests cover the quota and budget props for users and admins. No test calls OpenRouter: the agent is faked with `preventStrayPrompts()`. The simulated provider is covered scenario by scenario through the real analysis route, with the admin page and the dashboard. Planned: tests for policies and cost formulas.

---

## Deployment & CI/CD

- **Git flow:** GitHub Flow. Work on `feature/<name>`, open a pull request, get a peer review, merge into `main`. `main` is production.
- **CI (GitHub Actions, [`.github/workflows/tests.yml`](.github/workflows/tests.yml)):** runs on every pull request and every push to `main`, on PHP 8.4 and Node 22, with four jobs:
  - *PHP lint (Pint) and static analysis (Larastan)*
  - *Frontend lint, format, types and build*: `npm run build`, `npm run check`, `npm run types:check`
  - *Tests (Pest)*: `php artisan test` on SQLite in memory
  - *Tests on PostgreSQL 16*: the same suite on a `postgres:16` service container, plus the `postgres` test group, which SQLite skips

  Dependabot checks the workflow's GitHub Actions weekly.
- **Deploy (CD):** a fifth job, *Deploy to production (Hetzner)*, runs only on a push to `main` and only after the four CI jobs pass (GitHub Environment `production`, one deploy at a time, never cancelled midway). It builds on the runner (`composer install --no-dev`, `npm run build`), uploads an immutable release over SSH with rsync, links the shared `.env` and `storage`, runs `migrate --force` and `optimize`, switches the `current` symlink atomically, then health-checks `/up`. If the check fails, it rolls back to the previous release. The last 5 releases are kept. Server layout, one-time setup, required secrets and manual rollback: [`docs/deployment.md`](docs/deployment.md). Production URL is TBD.

---

## Project structure

```text
README.md
compose.yaml              # optional local PostgreSQL 16
.github/
├── workflows/tests.yml   # CI: Pint, Larastan, Vite+ check, vue-tsc, build, Pest
└── dependabot.yml
app/
├── Actions/Fortify/      # starter kit: user creation
├── Ai/Agents/            # laravel/ai agents: RecipeAnalysisAgent (prompt + strict schema)
├── Console/Commands/     # recipe:try, one real model call to check the setup
├── Enums/                # Allergen (closed list of 14), AiCallOutcome
├── Http/                 # settings controllers (starter kit), DashboardController, RecipeAnalysisController, Form Requests
├── Models/               # User, AiCallLog; (planned) Dish, DishAllergen, Ingredient, RecipeItem, MenuSection, WeeklyMenu
├── Providers/
├── Policies/             # (planned) owner scoping
└── Services/RecipeAnalysis/  # analyzer, validator of the model answer
config/                   # ai.php: OpenRouter provider and default model
database/
├── migrations/           # starter kit tables + ai_call_logs
├── factories/
└── seeders/              # (planned) demo data
resources/
├── css/
├── views/app.blade.php
└── js/
    ├── pages/            # Welcome, Dashboard, auth/*, settings/* (starter kit), recipes/Analyze
    ├── layouts/
    ├── components/       # starter kit components, ui/ = shadcn-vue
    ├── composables/
    ├── lib/
    └── types/
routes/                   # web.php, settings.php, console.php
tests/                    # Pest: starter kit tests, recipe analysis (fake model), validator
docs/
├── decisions/            # group decisions (D-001…), accepted by merging their PR
└── <first name>/         # each member's status, tickets and daily log
```

---

## Roadmap

| Week | Scope | Status |
|---|---|---|
| S1 (3 Nov) | Course kickoff, idea and team | ✅ |
| S2 (10 Nov) | README ✅, scope ✅, Laravel skeleton and CI (written and passing locally, first CI run on GitHub pending), continuous deployment to Hetzner (workflow written, first real deploy pending) | 🔜 in progress |
| S3 (17 Nov) | Laravel skeleton ✅, CI ✅, auth and roles, schema and seeders | ⬜ |
| S4 (24 Nov) | **Review 1**: O1 end to end with fake provider, then OpenRouter. Done: real OpenRouter call, validation, call log with billed cost. Not done: price list, food cost, saving dishes | 🔜 in progress |
| S5 (1 Dec) | Cost log ✅, admin dashboard ✅, quotas, O5 scenarios | 🔜 in progress |
| S6 (8 Dec) | QR menu, weekly menus, landing page, tiers | ⬜ |
| S7 (15 Dec) | **Review 2**: legal pages, account deletion, mobile polish, deploy | ⬜ |
| 3 Jan 2027, 23:59 | Submission | ⬜ |
| 5 Jan 2027 | Oral presentation | ⬜ |

---

## License

TBD. No `LICENSE` file yet. If a copyright holder is needed: © 2026 Marko Buhovac, Anyssa Ouahib, Jean-Marie BEYA MULUMBA.

## Authors

- Marko Buhovac
- Anyssa Ouahib
- Jean-Marie BEYA MULUMBA

School project, 5IDEV, Ifosup Wavre, 2026-2027
