---
paths:
    - app/**
    - resources/**
    - routes/**
---

# Strict Engineering, Security & Anti-Slop Rules

## 1. Stack & Architecture

- Target PHP 8.5+, Laravel 13, Tailwind CSS v4, and Vite+ (`vp`).
- **Zero Customer-Transaction Rule:** Never add end-customer checkout, escrow, or money-handling flows inside the product's core workflow. PayMongo (QR Ph + optional BPI Auto-Debit) is permitted ONLY on owner-only `/billing` SaaS subscription routes and signed webhook endpoints.
- Keep controllers and Livewire/Inertia handlers thin; place domain logic inside single-purpose `App\Actions\*` classes.
- Enforce `organization_id` tenant isolation, explicit `$fillable` properties, Policies, and passing Pest tests (happy path, invalid transitions, and cross-tenant 403/404 isolation) on every feature.

## 2. Built-In Monochrome Theme Lock (Light & Dark Adaptive)

- **Livewire 4 + Flux UI apps:** Stick strictly to the starter kit's built-in monochrome theme (`white` / `zinc-*` surfaces, default `--color-accent` in `zinc-800` light / `white` dark). Do NOT override `@theme` color tokens or add custom brand hues.
- **Vue 3 + shadcn-vue apps:** Stick strictly to the starter kit's built-in monochrome theme (default Neutral/Zinc CSS variables in `resources/css/app.css`: `bg-background`, `bg-card`, `bg-muted`, `border-border`, `text-foreground`, `text-muted-foreground`, `bg-primary`). Use built-in variants (`default`, `secondary`, `outline`, `ghost`, `destructive`) without hardcoding Tailwind hue classes (`bg-blue-*`, `bg-indigo-*`, `bg-emerald-*`, etc.).
- **Semantic Status Restraint:** Keep 95%+ of every screen pure monochrome across both light and dark modes. Color is permitted ONLY on small status dots, subtle badges, or `destructive` actions where operational urgency requires it—never on cards, tinted headers, or icon boxes.
- **BANNED UI PATTERNS:** No gradients, no glassmorphism, no decorative hero banners inside authenticated dashboards, no custom hex/OKLCH brand overrides, no fake/hardcoded KPI stats, no lorem ipsum, and no emoji spam in labels.

## 3. Complete Responsive Landing Page (`GET /`)

- Every app must ship a complete, production-ready public landing page on `GET /` replacing the starter kit's default `welcome` view. Never produce sterile wireframe boxes or plain text stacked inside identical `border-b` rectangles.
- **Full Responsive & Light/Dark Adaptation:**
    - Must adapt cleanly across mobile (`360px+`, zero horizontal overflow), tablet (`sm`/`md`), and desktop (`lg`/`xl`) in both light and dark modes using only the starter kit's built-in monochrome tokens.
    - Top navigation must be auth-aware (`Log in` + `Start Free Trial` for guests; `Open Workbench` / `Open Dashboard` for authenticated users) and collapse or wrap cleanly on small screens.
- **Mandatory High-Craft Monochrome Structure:**
    1. **Split Above-the-Fold Hero (`lg:grid-cols-12`):** Left column with a crisp eyebrow badge, sharp operational headline, concise value copy, primary/outline CTAs, and a 3-item monospace spec strip. Right column MUST render a realistic, miniature monochrome HTML/Tailwind preview of the app's actual core product artifact (and a working guest lookup/utility widget where applicable)—never empty marketing copy or stock illustrations.
    2. **Alternating Canvas Rhythm & Swiss Hairline Grids:** Alternate subtle monochrome surfaces (`bg-white` / `bg-zinc-50/60` in light; `dark:bg-zinc-950` / `dark:bg-zinc-900/30` in dark — or `bg-background` / `bg-muted/40` in shadcn-vue). Use `grid gap-px overflow-hidden rounded-xl border bg-zinc-200 dark:bg-zinc-800` (or `bg-border`) with inner cell fills for multi-column workflow and vertical strips so tablet (`sm:grid-cols-2`) and desktop (`lg:grid-cols-4`) dividers never break.
    3. **Typography & Iconography:** Pair `flux:icon` (Livewire) or `lucide-vue-next` (Vue) icons with `font-mono tabular-nums` for step indexes, codes, dates, and pricing figures.
    4. **Dynamic Tier-Bound Pricing:** Bind pricing cards directly to `App\Enums\PlanTier` (never hardcode amounts or seat caps). Create clear monochrome visual hierarchy on the higher tier using an inverted badge and crisp border ring (`border-zinc-900 ring-1 ring-zinc-900 dark:border-zinc-100 dark:ring-zinc-100` or `border-primary ring-1 ring-primary`).
    5. **Honest Footer & Legal Pages:** Include JMLahorra Software Development Services attribution plus concise, working monochrome `Terms` and `Privacy` routes. Zero fake testimonials, invented user counts, or placeholder partner logos.
- **Verification:** Include a Pest `LandingPageTest` asserting 200 status for guests and authenticated users, accurate `PlanTier` price rendering, and working interactive hero/lookup behavior.
