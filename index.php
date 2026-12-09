<?php
declare(strict_types=1);

/* EcoWealth landing page (repo root).
 *
 * The product line reads the catalogue, so the cards an administrator
 * edits in Admin → Products are the cards this page shows. All other
 * sections stay static markup. The page lives one folder above the
 * application, so media URLs are built from the app prefix.
 */

require __DIR__ . '/system/app/bootstrap.php';

try {
    $products = Product::all(true);
} catch (Throwable $e) {
    error_log('[ecowealth] landing page catalogue failed: ' . $e->getMessage());
    $products = [];
}

$landing_app = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/') . '/system/';

$landing_media = static function (?string $path) use ($landing_app): string {
    $path = trim((string) $path);

    return $path === ''
        ? $landing_app . 'assets/img/ecowealth-mark.png'
        : $landing_app . ltrim($path, '/');
};

?><!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta
      name="viewport"
      content="width=device-width, initial-scale=1, viewport-fit=cover"
    />
    <meta name="theme-color" content="#f5f3e9" />
    <meta
      name="description"
      content="Discover EcoWealth: a wellness and livelihood vision connecting informed product participation, customer relationships, community development and a growing digital platform."
    />
    <meta name="color-scheme" content="light" />
    <meta property="og:type" content="website" />
    <meta
      property="og:title"
      content="EcoWealth | Wellness for Life. Opportunity for Everyone."
    />
    <meta
      property="og:description"
      content="A wellness and livelihood vision connecting product participation, customer relationships and community growth."
    />
    <title>EcoWealth | Wellness for Life. Opportunity for Everyone.</title>
    <link rel="icon" type="image/png" href="assets/img/favicon.png" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,300..600;1,9..144,300..600&family=Instrument+Sans:wght@400;500;600;700&display=swap" onload="this.onload=null;this.rel='stylesheet'" />
    <noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,300..600;1,9..144,300..600&family=Instrument+Sans:wght@400;500;600;700&display=swap" /></noscript>
    <script>
      document.documentElement.classList.add("js");
    </script>
    <link rel="stylesheet" href="assets/css/style.css" />
  </head>
  <body>
    <a class="skip-link" href="#main">Skip to content</a>
    <div class="scroll-progress" aria-hidden="true">
      <span id="scrollProgress"></span>
    </div>

    <header class="site-header" id="siteHeader">
      <div class="nav-wrap">
        <a class="brand" href="#top" aria-label="EcoWealth home"
          ><img src="assets/img/logo.webp" alt="EcoWealth logo" decoding="async" fetchpriority="high"
        /></a>
        <nav class="nav-links" id="desktopNav" aria-label="Main navigation">
          <a href="#vision">Vision</a><a href="#mission">Mission</a
          ><a href="#products">Products</a><a href="#community">Community</a
          ><a href="#preview">Platform preview</a>
        </nav>
        <a class="button button-primary nav-cta" href="#preview"
          >Explore the concept
          <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.8"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <path d="M7 17 17 7M7 7h10v10" /></svg
        ></a>
        <button
          class="menu-toggle"
          id="menuToggle"
          type="button"
          aria-label="Open navigation"
          aria-expanded="false"
          aria-controls="mobileNav"
        >
          <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.8"
            stroke-linecap="round"
          >
            <path d="M4 7h16M4 12h16M4 17h16" />
          </svg>
        </button>
      </div>
    </header>
    <div class="nav-scrim" id="navScrim" aria-hidden="true"></div>
    <aside class="mobile-nav" id="mobileNav" aria-hidden="true" inert>
      <div class="mobile-nav-head">
        <div class="mobile-brand">
          <img src="assets/img/logo.webp" alt="" loading="lazy" decoding="async" />
          <div>
            <strong>EcoWealth</strong><span>Health · Wealth · Livelihood</span>
          </div>
        </div>
        <button
          class="mobile-nav-close"
          id="mobileNavClose"
          type="button"
          aria-label="Close navigation"
        >
          <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.8"
            stroke-linecap="round"
          >
            <path d="m6 6 12 12M18 6 6 18" />
          </svg>
        </button>
      </div>
      <nav class="mobile-nav-links" aria-label="Mobile navigation">
        <a href="#vision"><small>01</small> Vision</a
        ><a href="#mission"><small>02</small> Mission</a
        ><a href="#products"><small>03</small> Products</a
        ><a href="#community"><small>04</small> Community</a
        ><a href="#journey"><small>05</small> The journey</a
        ><a href="#preview"><small>06</small> Platform preview</a>
      </nav>
      <div class="mobile-nav-foot">
        <a class="button button-gold" href="#preview"
          >Explore the concept
          <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.8"
          >
            <path d="M7 17 17 7M7 7h10v10" /></svg
        ></a>
        <p>Wellness for Life. Opportunity for Everyone.</p>
      </div>
    </aside>

    <main id="main">
      <section class="hero" id="top" aria-labelledby="hero-title">
        <div class="container hero-grid">
          <div class="hero-copy">
            <div class="hero-eyebrow">A wellness and livelihood ecosystem</div>
            <h1 id="hero-title">
              <span class="line"><span>Wellness for life.</span></span
              ><span class="line"
                ><span><em>Opportunity</em> for everyone.</span></span
              >
            </h1>
            <svg
              class="hero-flourish"
              viewBox="0 0 240 18"
              fill="none"
              aria-hidden="true"
            >
              <path d="M2 13C50 2 82 2 112 8c30 6 58 7 126-6" />
              <path class="faint" d="M5 17c54-7 92-5 126-1 34 4 64 1 105-8" />
            </svg>
            <p>
              We believe well-being goes beyond health. It is also about
              meaningful connections, productive participation and creating
              better possibilities for our families and communities.
            </p>
            <div class="hero-actions">
              <a class="button button-primary" href="#vision"
                >Discover our vision
                <svg
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                >
                  <path d="M5 12h14M13 5l7 7-7 7" /></svg></a
              ><a class="button button-ghost" href="#community"
                >Explore the community</a
              >
            </div>
            <div class="hero-note">
              <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.7"
                stroke-linecap="round"
                stroke-linejoin="round"
              >
                <path d="M12 21s8-4 8-11V5l-8-3-8 3v5c0 7 8 11 8 11Z" />
                <path d="m8.5 12 2.2 2.2 4.8-5" /></svg
              ><span
                >A people-first vision connecting wellness, enterprise and
                community.</span
              >
            </div>
            <div class="hero-proof" aria-label="Our focus">
              <span class="proof-item"><i></i> Real products</span
              ><span class="proof-item"><i></i> Meaningful relationships</span
              ><span class="proof-item"><i></i> Shared progress</span>
            </div>
          </div>
          <div
            class="hero-art"
            id="heroArt"
            aria-label="Animated botanical illustration representing the EcoWealth pillars"
          >
            <div class="art-halo" data-depth="0.4"></div>
            <div class="art-orbit circle" aria-hidden="true">
              <span class="orbit-traveler"><i class="orbit-dot"></i></span>
            </div>
            <div class="art-orbit" aria-hidden="true">
              <span class="orbit-traveler"><i class="orbit-dot"></i></span>
            </div>
            <div class="art-orbit two" aria-hidden="true">
              <span class="orbit-traveler"><i class="orbit-dot"></i></span>
            </div>
            <svg
              class="hero-plant"
              viewBox="0 0 480 500"
              fill="none"
              aria-hidden="true"
            >
              <defs>
                <linearGradient
                  id="leafOne"
                  x1="84"
                  y1="344"
                  x2="241"
                  y2="76"
                  gradientUnits="userSpaceOnUse"
                >
                  <stop stop-color="#7bad4c" />
                  <stop offset="1" stop-color="#2f8a4c" />
                </linearGradient>
                <linearGradient
                  id="leafTwo"
                  x1="246"
                  y1="353"
                  x2="399"
                  y2="48"
                  gradientUnits="userSpaceOnUse"
                >
                  <stop stop-color="#1f6c43" />
                  <stop offset="1" stop-color="#55a45a" />
                </linearGradient>
                <linearGradient
                  id="leafThree"
                  x1="191"
                  y1="360"
                  x2="83"
                  y2="216"
                  gradientUnits="userSpaceOnUse"
                >
                  <stop stop-color="#9abb65" />
                  <stop offset="1" stop-color="#6c9d48" />
                </linearGradient>
              </defs>
              <g class="leaf-left">
                <path
                  d="M225 382C111 342 42 253 70 159c17-58 79-94 159-99 23 94 18 187-4 263"
                  fill="url(#leafOne)"
                />
                <path
                  d="M225 382C191 272 139 193 87 150"
                  stroke="#f5f3e9"
                  stroke-width="6"
                  stroke-linecap="round"
                  opacity=".85"
                />
                <path
                  d="M143 222 112 211M178 278l-44-4"
                  stroke="#f5f3e9"
                  stroke-width="3"
                  stroke-linecap="round"
                  opacity=".55"
                />
              </g>
              <g class="leaf-right">
                <path
                  d="M232 385C194 248 246 104 371 35c54 88 62 177 20 261-34 66-91 98-159 89Z"
                  fill="url(#leafTwo)"
                />
                <path
                  d="M232 385c26-124 71-236 139-341"
                  stroke="#f5f3e9"
                  stroke-width="6"
                  stroke-linecap="round"
                  opacity=".85"
                />
                <path
                  d="m286 266 43-23M314 198l45-9"
                  stroke="#f5f3e9"
                  stroke-width="3"
                  stroke-linecap="round"
                  opacity=".55"
                />
              </g>
              <g class="leaf-small">
                <path
                  d="M225 380c-74 6-129-35-139-94 45-27 100-26 138 10 22 21 26 52 1 84Z"
                  fill="url(#leafThree)"
                />
                <path
                  d="m225 380-106-82"
                  stroke="#f5f3e9"
                  stroke-width="5"
                  stroke-linecap="round"
                  opacity=".85"
                />
              </g>
              <path
                class="stem"
                d="M226 386c-5 35-9 64-9 91m9-91c28 39 58 55 93 55 30 0 51-22 51-49 0-24-17-41-41-41h-25"
                stroke="#176b91"
                stroke-width="12"
                stroke-linecap="round"
                stroke-linejoin="round"
              />
              <path
                d="M193 477h83"
                stroke="#176b91"
                stroke-width="12"
                stroke-linecap="round"
              />
              <circle cx="225" cy="372" r="8" fill="#e8d3a4" />
            </svg>
            <div
              class="product-showcase"
              id="productShowcase"
              aria-hidden="true"
            >
              <img
                class="product-shot"
                id="productShot"
                alt=""
                draggable="false"
                decoding="async"
              />
            </div>
            <div class="seed-field" aria-hidden="true">
              <i style="--i: 0"></i><i style="--i: 1"></i><i style="--i: 2"></i
              ><i style="--i: 3"></i><i style="--i: 4"></i><i style="--i: 5"></i
              ><i style="--i: 6"></i><i style="--i: 7"></i><i style="--i: 8"></i
              ><i style="--i: 9"></i><i style="--i: 10"></i>
            </div>
            <div class="float-card float-health">
              <span class="float-icon"
                ><svg
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                >
                  <path
                    d="M12 21s-8-4.5-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 10c0 6.5-8 11-8 11Z"
                  />
                  <path d="M8 12h2l1.2-2.5L13 15l1.2-3H16" /></svg></span
              ><span
                ><strong>Health</strong><small>Everyday well-being</small></span
              >
            </div>
            <div class="float-card float-wealth">
              <span class="float-icon"
                ><svg
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                >
                  <path d="M3 17 9 11l4 4 8-9M15 6h6v6M4 21h16" /></svg></span
              ><span
                ><strong>Wealth</strong
                ><small>Economic participation</small></span
              >
            </div>
            <div class="float-card float-livelihood">
              <span class="float-icon"
                ><svg
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                >
                  <path d="M3 20h18M5 20V9l7-5 7 5v11M9 20v-6h6v6" />
                  <path d="M9 9h.01M15 9h.01" /></svg></span
              ><span
                ><strong>Livelihood</strong
                ><small>Paths to participate</small></span
              >
            </div>
            <div class="art-caption">Growing better, together</div>
          </div>
        </div>
      </section>

      <div class="brand-strip">
        <div class="container brand-strip-inner">
          <span class="brand-strip-label">Our shared direction</span>
          <div class="brand-values">
            <span><i></i> HEALTH</span><span><i></i> WEALTH</span
            ><span><i></i> LIVELIHOOD</span>
          </div>
        </div>
      </div>

      <section class="section vision" id="vision">
        <div class="container vision-grid">
          <div class="vision-art" data-reveal>
            <svg
              class="vision-rings"
              id="visionRings"
              aria-hidden="true"
              focusable="false"
            ></svg>
            <svg
              class="vision-leaf"
              viewBox="0 0 440 420"
              fill="none"
              aria-hidden="true"
            >
              <defs>
                <linearGradient
                  id="visionLeaf"
                  x1="78"
                  y1="338"
                  x2="330"
                  y2="35"
                  gradientUnits="userSpaceOnUse"
                >
                  <stop stop-color="#83ae58" />
                  <stop offset="1" stop-color="#236c42" />
                </linearGradient>
              </defs>
              <path
                d="M217 352C112 292 87 192 148 113c39-50 104-71 177-63-2 112-36 211-108 302Z"
                fill="url(#visionLeaf)"
              />
              <path
                d="M217 352C228 239 275 141 325 67"
                stroke="#f5f3e9"
                stroke-width="6"
                stroke-linecap="round"
              />
              <path
                d="m261 250 58-25M280 192l40-5M205 295l-56-51"
                stroke="#f5f3e9"
                stroke-width="3"
                stroke-linecap="round"
                opacity=".55"
              />
              <path
                d="M217 352c-8 22-11 39-11 52"
                stroke="#176b91"
                stroke-width="11"
                stroke-linecap="round"
              />
              <path
                d="M206 404h70c18 0 30-12 30-29v-20h25c17 0 29-13 29-30v-18c0-16-12-28-29-28h-19"
                stroke="#176b91"
                stroke-width="11"
                stroke-linecap="round"
                stroke-linejoin="round"
              />
            </svg>
            <div class="vision-quote">
              “Wellness should create a positive impact beyond ourselves.”
            </div>
          </div>
          <div class="vision-copy" data-reveal data-delay="1">
            <span class="section-kicker">Vision</span>
            <h2 class="section-heading">
              A fuller picture of what it means to thrive.
            </h2>
            <p>
              We see wellness as more than a personal goal. It is also about the
              relationships we build, the work we contribute and the
              opportunities we help create around us.
            </p>
            <p>
              EcoWealth brings these ideas together through a wellness-oriented
              product ecosystem and a community framework designed to encourage
              participation, entrepreneurship and leadership development.
            </p>
            <div class="vision-points">
              <div class="vision-point">
                <i class="check"
                  ><svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2.2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  >
                    <path d="m5 12 4 4L19 6" /></svg
                ></i>
                <div>
                  <strong>Products with a purpose</strong
                  ><span
                    >Encouraging informed choices around everyday wellness and
                    product use.</span
                  >
                </div>
              </div>
              <div class="vision-point">
                <i class="check"
                  ><svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2.2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  >
                    <path d="m5 12 4 4L19 6" /></svg
                ></i>
                <div>
                  <strong>People at the center</strong
                  ><span
                    >Building genuine customer relationships and supportive
                    community connections.</span
                  >
                </div>
              </div>
              <div class="vision-point">
                <i class="check"
                  ><svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2.2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  >
                    <path d="m5 12 4 4L19 6" /></svg
                ></i>
                <div>
                  <strong>Progress with responsibility</strong
                  ><span
                    >Connecting participation and leadership development to
                    clearly defined program rules.</span
                  >
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>

      <section class="section pillars" id="mission">
        <div class="container">
          <div class="section-head center" data-reveal>
            <span class="section-kicker">Mission</span>
            <h2>A mission for a more meaningful life.</h2>
            <p>
              Our philosophy is simple: a stronger future is built by caring for
              our well-being, recognizing opportunities and creating ways to
              contribute.
            </p>
          </div>
          <div class="pillar-grid">
            <article class="pillar-card health" data-reveal>
              <div class="pillar-top">
                <div class="pillar-icon">
                  <svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  >
                    <path
                      d="M12 21s-8-4.5-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 10c0 6.5-8 11-8 11Z"
                    />
                    <path d="M8 12h2l1.2-2.5L13 15l1.2-3H16" />
                  </svg>
                </div>
                <span class="pillar-num">01 / WELL-BEING</span>
              </div>
              <h3>Health</h3>
              <p>
                Wellness begins with everyday choices. We aim to cultivate a
                community that values personal well-being, informed decisions
                and products that support a wellness-oriented lifestyle.
              </p>
              <span class="pillar-tag">Care for everyday life</span>
            </article>
            <article class="pillar-card wealth" data-reveal data-delay="1">
              <div class="pillar-top">
                <div class="pillar-icon">
                  <svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  >
                    <path d="M3 17 9 11l4 4 8-9M15 6h6v6M4 21h16" />
                  </svg>
                </div>
                <span class="pillar-num">02 / PARTICIPATION</span>
              </div>
              <h3>Wealth</h3>
              <p>
                Economic progress grows from initiative, learning and productive
                activity. We encourage entrepreneurship, customer relationships
                and responsible business development.
              </p>
              <span class="pillar-tag">Build through participation</span>
            </article>
            <article class="pillar-card livelihood" data-reveal data-delay="2">
              <div class="pillar-top">
                <div class="pillar-icon">
                  <svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  >
                    <path d="M3 20h18M5 20V9l7-5 7 5v11M9 20v-6h6v6" />
                    <path d="M9 9h.01M15 9h.01" />
                  </svg>
                </div>
                <span class="pillar-num">03 / OPPORTUNITY</span>
              </div>
              <h3>Livelihood</h3>
              <p>
                We want people to have opportunities to develop business skills,
                participate in product distribution, build relationships and
                pursue meaningful livelihood activities.
              </p>
              <span class="pillar-tag">Create paths forward</span>
            </article>
          </div>
        </div>
      </section>

      <section class="section foundation" id="products">
        <div class="container">
          <div class="section-head" data-reveal>
            <span class="section-kicker">Products</span>
            <h2>A real foundation, built on real products.</h2>
            <p>
              For EcoWealth, the story begins with wellness-oriented products
              and the people they serve. The growth platform is being designed
              to connect product understanding, genuine customer relationships,
              repeat activity and responsible team development.
            </p>
          </div>
          <div class="foundation-grid">
            <div class="foundation-steps">
              <article class="foundation-step" data-reveal>
                <span class="foundation-step-no">01</span>
                <div>
                  <h3>Understand the products</h3>
                  <p>
                    Start with clear product information, intended use and
                    informed choices. Product details should be grounded in
                    official descriptions and documentation.
                  </p>
                </div>
              </article>
              <article class="foundation-step" data-reveal data-delay="1">
                <span class="foundation-step-no">02</span>
                <div>
                  <h3>Build genuine relationships</h3>
                  <p>
                    Listen to customer needs and share accurate information.
                    Trust is built through honest conversations, not pressure or
                    exaggerated promises.
                  </p>
                </div>
              </article>
              <article class="foundation-step" data-reveal data-delay="2">
                <span class="foundation-step-no">03</span>
                <div>
                  <h3>Support ongoing product activity</h3>
                  <p>
                    Repeat purchases are a distinct part of the simulator's
                    model, connecting continued product activity with its
                    Unilevel mechanism.
                  </p>
                </div>
              </article>
              <article class="foundation-step" data-reveal data-delay="3">
                <span class="foundation-step-no">04</span>
                <div>
                  <h3>Develop people and teams</h3>
                  <p>
                    Community and leadership development add another dimension,
                    with separate matrix, referral and Royalty progression
                    mechanics.
                  </p>
                </div>
              </article>
            </div>
            <div
              class="foundation-art"
              id="foundationArt"
              data-reveal
              data-delay="1"
              aria-label="Illustration of product activity, customers, repeat purchases and community development"
            >
              <div class="foundation-orbit"></div>
              <div class="foundation-orbit orbit-two"></div>
              <div class="foundation-core">
                <span class="foundation-core-title">PRODUCT</span
                ><small>AT THE CENTER</small>
              </div>
              <div
                class="product-showcase"
                id="foundationShowcase"
                aria-hidden="true"
              >
                <img
                  class="product-shot"
                  id="foundationShot"
                  alt=""
                  draggable="false"
                  decoding="async"
                />
              </div>
              <div class="foundation-node node-product">
                <span class="node-icon"
                  ><svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  >
                    <path d="M5 7h14l-1 13H6L5 7Z" />
                    <path d="M9 8V5a3 3 0 0 1 6 0v3" /></svg></span
                ><span>Product knowledge<small>Clear information</small></span>
              </div>
              <div class="foundation-node node-customer">
                <span class="node-icon"
                  ><svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  >
                    <circle cx="9" cy="8" r="3" />
                    <path
                      d="M3 20v-1a6 6 0 0 1 12 0v1M17 8a3 3 0 0 1 0 6M18 16a4 4 0 0 1 3 4"
                    /></svg></span
                ><span>Customers<small>Real relationships</small></span>
              </div>
              <div class="foundation-node node-repeat">
                <span class="node-icon"
                  ><svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  >
                    <path d="M20 7v5h-5M4 17v-5h5" />
                    <path
                      d="M5.5 9A7 7 0 0 1 18 6l2 1M4 17l2 1a7 7 0 0 0 12.5-3"
                    /></svg></span
                ><span>Repeat activity<small>Ongoing engagement</small></span>
              </div>
              <div class="foundation-node node-community">
                <span class="node-icon"
                  ><svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  >
                    <circle cx="12" cy="7" r="3" />
                    <path
                      d="M5 20v-1a7 7 0 0 1 14 0v1M4 11l2 2 3-3M20 11l-2 2-3-3"
                    /></svg></span
                ><span>Community<small>Shared development</small></span>
              </div>
              <div class="foundation-caption">
                A people-first product ecosystem
              </div>
            </div>
          </div>
          <div class="product-line">
            <div class="product-line-head" data-reveal>
              <div>
                <span class="section-kicker">The product line-up</span>
                <h3>Wellness products at the centre of the model.</h3>
              </div>
              <p>
                A focused range of coffee blends, capsule supplements and daily
                eye care — introduced through clear information, honest
                conversations and ongoing customer relationships.
              </p>
            </div>
                        <div class="product-grid" data-reveal data-delay="1">
<?php foreach ($products as $index => $product): ?>
<?php
    $cardImage = $landing_media($product['image_url'] ?? null);
    $cardLine  = trim((string) ($product['category'] ?? ''));
    $cardPack  = trim((string) ($product['pack_size'] ?? ''));
    $cardSub   = trim((string) ($product['short_description'] ?? ''));
    $cardText  = trim((string) ($product['description'] ?? ''));
?>
              <article class="product-card">
                <div class="product-card-head">
                  <span class="product-index"><?= sprintf('%02d', $index + 1) ?> / <?= e($cardLine !== '' ? $cardLine : 'Product') ?></span
                  ><?php if ($cardPack !== ''): ?><span class="product-chip"><?= e($cardPack) ?></span><?php endif; ?>
                </div>
                <div class="product-figure">
                  <img
                    src="<?= e($cardImage) ?>"
                    alt="<?= e((string) $product['name']) ?>"
                    loading="lazy"
                    decoding="async"
                  />
                </div>
                <h3><?= e((string) $product['name']) ?></h3>
<?php if ($cardSub !== ''): ?>
                <p class="product-sub"><?= e($cardSub) ?></p>
<?php endif; ?>
<?php if ($cardText !== ''): ?>
                <p class="product-detail"><?= e($cardText) ?></p>
<?php endif; ?>
              </article>
<?php endforeach; ?>
          </div>
        </div>
      </section>

      <section class="section ecosystem" id="community">
        <div class="container">
          <div class="ecosystem-head">
            <div class="section-head" data-reveal>
              <span class="section-kicker">Community</span>
              <h2>One community.<br />Five dimensions of progress.</h2>
            </div>
            <p class="section-intro" data-reveal data-delay="1">
              The developing platform brings several mechanisms together under
              one sponsor network and one community, while tracking different
              forms of participation, qualification and progression.
            </p>
          </div>
          <div class="ecosystem-grid">
            <article class="system-card" data-reveal>
              <div class="system-head">
                <span class="system-index">01 / MATRIX</span
                ><span class="system-icon"
                  ><svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                  >
                    <rect x="3" y="3" width="5" height="5" rx="1" />
                    <rect x="16" y="3" width="5" height="5" rx="1" />
                    <rect x="9.5" y="16" width="5" height="5" rx="1" />
                    <path d="M8 5.5h8M18.5 8v4.5L12 16" /></svg
                ></span>
              </div>
              <h3>General Harvest</h3>
              <p>
                A shared matrix where qualifying members contribute to the
                progression of a larger community structure.
              </p>
            </article>
            <article class="system-card" data-reveal data-delay="1">
              <div class="system-head">
                <span class="system-index">02 / TEAM</span
                ><span class="system-icon"
                  ><svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  >
                    <circle cx="12" cy="6" r="3" />
                    <circle cx="5" cy="18" r="2.5" />
                    <circle cx="19" cy="18" r="2.5" />
                    <path d="M12 9v4M5 15v-2h14v2" /></svg
                ></span>
              </div>
              <h3>Team Harvest</h3>
              <p>
                An individual team matrix that develops as qualifying members
                join your organization over time.
              </p>
            </article>
            <article class="system-card" data-reveal data-delay="2">
              <div class="system-head">
                <span class="system-index">03 / LEADERSHIP</span
                ><span class="system-icon"
                  ><svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  >
                    <path
                      d="m12 3 2.6 5.3 5.9.9-4.3 4.2 1 5.9-5.2-2.8-5.2 2.8 1-5.9-4.3-4.2 5.9-.9L12 3Z"
                    /></svg
                ></span>
              </div>
              <h3>Royalty</h3>
              <p>
                A five-stage leadership ladder from Member to Director, based on
                defined team-development milestones.
              </p>
            </article>
            <article class="system-card" data-reveal data-delay="1">
              <div class="system-head">
                <span class="system-index">04 / PRODUCT ACTIVITY</span
                ><span class="system-icon"
                  ><svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  >
                    <path d="M5 7h14l-1 13H6L5 7Z" />
                    <path d="M9 8V5a3 3 0 0 1 6 0v3M8 12h8" /></svg
                ></span>
              </div>
              <h3>Unilevel</h3>
              <p>
                A repeat-purchase mechanism connecting product activity with a
                multi-level reward structure and monthly activity criteria.
              </p>
            </article>
            <article class="system-card" data-reveal data-delay="2">
              <div class="system-head">
                <span class="system-index">05 / REFERRAL</span
                ><span class="system-icon"
                  ><svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  >
                    <circle cx="12" cy="5" r="3" />
                    <circle cx="5" cy="18" r="2.5" />
                    <circle cx="19" cy="18" r="2.5" />
                    <path d="M12 8v4M12 12H5v3M12 12h7v3" /></svg
                ></span>
              </div>
              <h3>Indirect Referral</h3>
              <p>
                A structured mechanism that recognizes the wider sponsor network
                through multiple upline levels.
              </p>
            </article>
          </div>
          <div class="model-note" data-reveal>
            <svg
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="1.8"
              stroke-linecap="round"
              stroke-linejoin="round"
            >
              <circle cx="12" cy="12" r="9" />
              <path d="M12 11v5M12 8h.01" />
            </svg>
            <div>
              <strong>One sponsor network, several distinct mechanisms.</strong
              >The simulator models General Harvest, Team Harvest, Royalty,
              Unilevel and Indirect Referral separately. Their qualification
              triggers and calculations are not interchangeable. Explore the
              sandbox for the prototype logic; the production program's final
              terms and any compensation rules must be published separately.
            </div>
          </div>
        </div>
      </section>

      <section class="section journey" id="journey">
        <div class="container">
          <div class="section-head center" data-reveal>
            <span class="section-kicker">How the journey unfolds</span>
            <h2>Start with participation.<br />Grow through connection.</h2>
            <p>
              A simple view of the journey the platform is being designed to
              support.
            </p>
          </div>
          <div class="journey-grid">
            <article class="journey-step" data-reveal>
              <span class="step-no">STEP 01</span>
              <h3>Discover</h3>
              <p>
                Learn about the wellness products and the wider EcoWealth
                vision.
              </p>
            </article>
            <article class="journey-step" data-reveal data-delay="1">
              <span class="step-no">STEP 02</span>
              <h3>Participate</h3>
              <p>
                Build product familiarity and meaningful customer and community
                relationships.
              </p>
            </article>
            <article class="journey-step" data-reveal data-delay="2">
              <span class="step-no">STEP 03</span>
              <h3>Develop</h3>
              <p>
                Connect with others, support team development and follow shared
                milestones.
              </p>
            </article>
            <article class="journey-step" data-reveal data-delay="3">
              <span class="step-no">STEP 04</span>
              <h3>Progress</h3>
              <p>
                Explore qualification and leadership progression as the
                community grows.
              </p>
            </article>
          </div>
        </div>
      </section>

      <section class="preview" id="preview">
        <div class="container preview-grid">
          <div class="preview-copy" data-reveal>
            <span class="section-kicker">A system in the making</span>
            <h2 class="section-heading">See the growth model taking shape.</h2>
            <p class="section-intro">
              The current interactive simulator is an experimental playground
              for exploring matrix progression, team development, leadership
              qualifications and product activity. It is an early look at the
              ideas behind the platform.
            </p>
            <a class="button button-gold" href="simulator.html"
              >Explore the sandbox
              <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
                stroke-linejoin="round"
              >
                <path d="M5 12h14M13 5l7 7-7 7" /></svg
            ></a>
            <div class="preview-note">
              <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
                stroke-linejoin="round"
              >
                <circle cx="12" cy="12" r="9" />
                <path d="M12 11v5M12 8h.01" /></svg
              ><span
                >Demonstration only. The sandbox uses illustrative figures and
                rules that may change before the production platform is
                developed.</span
              >
            </div>
          </div>
          <div
            class="dashboard"
            data-reveal
            data-delay="1"
            aria-label="Illustrative platform interface, not a live account"
          >
            <div class="dash-top">
              <span
                >GROWTH OVERVIEW
                <small style="opacity: 0.5"> / CONCEPT PREVIEW</small></span
              ><span class="dash-status">IN DEVELOPMENT</span>
            </div>
            <div class="dash-stats">
              <div class="dash-stat">
                <small>Network</small><strong>—</strong
                ><span>Community view</span>
              </div>
              <div class="dash-stat">
                <small>Team progress</small><strong>—</strong
                ><span>Matrix activity</span>
              </div>
              <div class="dash-stat">
                <small>Leadership</small><strong>—</strong
                ><span>Rank pathway</span>
              </div>
            </div>
            <div class="dash-main">
              <div class="dash-panel">
                <div class="dash-panel-title">MATRIX PROGRESSION</div>
                <div class="matrix" aria-hidden="true">
                  <span></span><span></span><span></span><span></span
                  ><span></span><span></span><span></span><span></span
                  ><span></span>
                </div>
              </div>
              <div class="dash-panel">
                <div class="dash-panel-title">LEADERSHIP PATH</div>
                <div class="rank-list">
                  <div class="rank-row"><i></i> Member <b>01</b></div>
                  <div class="rank-row"><i></i> Leader <b>02</b></div>
                  <div class="rank-row"><i></i> Supervisor <b>03</b></div>
                  <div class="rank-row"><i></i> Manager <b>04</b></div>
                  <div class="rank-row"><i></i> Director <b>05</b></div>
                </div>
              </div>
            </div>
            <div class="dash-bottom">
              <span>Illustrative interface</span
              ><span>Production platform in development</span>
            </div>
          </div>
        </div>
      </section>

      <section class="section questions" id="questions">
        <div class="container faq-grid">
          <div class="faq-intro" data-reveal>
            <span class="section-kicker">A few things to know</span>
            <h2 class="section-heading">Clarity comes first.</h2>
            <p>
              EcoWealth is developing its company presentation and digital
              participation platform. These answers explain the current preview
              without presenting the sandbox as a finished commercial program.
            </p>
          </div>
          <div class="faq-list" data-reveal data-delay="1">
            <details>
              <summary>Is this the finished EcoWealth platform?</summary>
              <p>
                No. This website introduces the company vision and gives a
                preliminary look at the growth concept. The production platform
                is still being developed.
              </p>
            </details>
            <details>
              <summary>Are the simulator figures actual payouts?</summary>
              <p>
                No. The simulator is an experimental, browser-based sandbox. Its
                figures and calculations are illustrative only; it does not
                process real purchases, financial transactions or payouts.
              </p>
            </details>
            <details>
              <summary>What products does EcoWealth offer?</summary>
              <p>
                This landing page does not publish a product catalogue. Specific
                product names, descriptions, ingredients, prices and
                availability should be checked against the official product
                information when it is released.
              </p>
            </details>
            <details>
              <summary>How does the growth model work?</summary>
              <p>
                The current simulator demonstrates five separate mechanisms:
                General Harvest, Team Harvest, Royalty, Unilevel and Indirect
                Referral. They share a sponsor network but have different
                qualification and activity rules. The simulator is the best
                place to explore how the prototype behaves.
              </p>
            </details>
            <details>
              <summary>
                Does registration or inviting someone guarantee compensation?
              </summary>
              <p>
                No compensation or income is guaranteed. The simulator includes
                an Indirect Referral calculation triggered by registration,
                alongside separate matrix, leadership and repeat-purchase
                calculations. Any real-world eligibility, amounts and payment
                conditions must be stated in the finalized official program
                rules.
              </p>
            </details>
            <details>
              <summary>Is this an investment offer?</summary>
              <p>
                This page presents a wellness, product-participation and
                livelihood concept. It does not offer an investment, promise
                returns or guarantee earnings. Review official program terms
                before making any participation or purchase decision.
              </p>
            </details>
            <details>
              <summary>
                Does the company make medical claims about its products?
              </summary>
              <p>
                This preview makes no claim that any product diagnoses, treats,
                cures or prevents disease. Product-specific claims should be
                supported by the official label and applicable product
                authorizations.
              </p>
            </details>
          </div>
        </div>
      </section>

      <section class="closing">
        <div class="container closing-inner" data-reveal>
          <span class="section-kicker">The EcoWealth vision</span>
          <h2>
            Growing wellness.<br />Creating opportunities.<br /><em
              >Building livelihoods.</em
            >
          </h2>
          <p>
            We believe stronger communities are built when people can care for
            their well-being, participate meaningfully and move forward
            together.
          </p>
          <a class="button button-primary" href="#preview"
            >Explore the concept
            <svg
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="1.8"
              stroke-linecap="round"
              stroke-linejoin="round"
            >
              <path d="M5 12h14M13 5l7 7-7 7" /></svg
          ></a>
          <p class="disclaimer">
            This website and the linked simulator are preliminary
            demonstrations. They do not represent an offer of guaranteed income,
            investment returns or financial benefits. Any future rewards will be
            subject to finalized program rules, eligibility requirements, actual
            qualifying activity and applicable laws. Product descriptions and
            wellness claims will be provided separately and should be assessed
            on their own merits.
          </p>
        </div>
      </section>
    </main>

    <footer class="site-footer">
      <div class="container">
        <div class="footer-top">
          <div class="footer-brand">
            <a href="#top" aria-label="Back to top"
              ><img src="assets/img/logo.webp" alt="EcoWealth" loading="lazy" decoding="async"
            /></a>
            <div class="footer-tagline">
              Wellness for Life. Opportunity for Everyone.
            </div>
          </div>
          <nav class="footer-nav" aria-label="Footer navigation">
            <a href="#vision">Vision</a><a href="#mission">Mission</a
            ><a href="#products">Products</a><a href="#community">Community</a
            ><a href="#journey">The journey</a
            ><a href="#preview">Sandbox preview</a>
          </nav>
        </div>
        <div class="footer-bottom">
          <span>© <span id="year"></span> EcoWealth. All rights reserved.</span
          ><span>Health · Wealth · Livelihood</span>
        </div>
      </div>
    </footer>

    <div class="mobile-cta" id="mobileCta">
      <a class="button button-primary" href="#preview"
        >Explore the concept
        <svg
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="1.8"
        >
          <path d="M5 12h14M13 5l7 7-7 7" /></svg></a
      ><a class="button button-ghost" href="#mission">Our mission</a>
    </div>
    <button class="to-top" id="toTop" type="button" aria-label="Back to top">
      <svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
        stroke-linejoin="round"
      >
        <path d="m5 12 7-7 7 7M12 5v14" />
      </svg>
    </button>

    <script src="assets/js/script.js" defer></script>
  </body>
</html>
