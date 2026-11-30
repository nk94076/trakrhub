#!/usr/bin/env python3
"""Builds the static adzvio.com website into ../website/.

Company name is fixed (AdHook Media Pvt. Ltd.). {{ADDRESS}}, {{EMAIL}} and {{PHONE}} stay as
placeholders and are filled on the server by deploy/sync-website.sh from /etc/adzvio-site.env.
Run: python3 deploy/build_website.py
"""
import os, html, re

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "website")
APP = "https://app.adzvio.com"
SITE = "https://adzvio.com"
CO = "AdHook Media Pvt. Ltd."
UPDATED = "30 November 2026"
YEAR = "2026"

LOGO = '<svg viewBox="0 0 32 32" aria-hidden="true"><rect width="32" height="32" rx="10" fill="#0B8A6B"/><path d="M9.5 10.5h12.5L10 21.5h11" fill="none" stroke="#fff" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"/><circle cx="23.8" cy="21.5" r="2.6" fill="#F2B705"/></svg>'

NAV = [("/features/", "Features"), ("/google-ads-click-tracking/", "Google Ads tracking"), ("/pricing/", "Pricing"),
       ("/docs/click-tracking/", "Docs"), ("/about/", "About"), ("/contact/", "Contact")]

# Working example on the live tracker (campaign 1 of account 1)
EX_TEMPLATE = APP + "/click.php?offer_id=1&aff_id=1&sub1={gclid}&force_transparent=true&redirection_url={lpurl}"
EX_LIVE = APP + "/click.php?offer_id=1&aff_id=1&sub1=test&force_transparent=true&redirection_url=https%3A%2F%2Fadzvio.com%2F%3Futm_source%3Dgoogle"
EX_BAD = APP + "/click.php?offer_id=1&aff_id=1&force_transparent=true&redirection_url=http%3A%2F%2F127.0.0.1%2F"


def ic(path):
    return ('<div class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" '
            'stroke-linecap="round" stroke-linejoin="round">' + path + '</svg></div>')


def e(s):
    return html.escape(s, quote=True)


def add_toc(body):
    """Docs and legal pages: give every h2 inside .prose an id and put a sticky contents list beside it."""
    if '<div class="prose">' not in body:
        return body
    items = []
    def fix(m):
        attrs, text = m.group(1), m.group(2)
        idm = re.search(r'id="([^"]+)"', attrs)
        hid = idm.group(1) if idm else re.sub(r'[^a-z0-9]+', '-', re.sub(r'<[^>]+>', '', text).lower()).strip('-')
        items.append((hid, re.sub(r'<[^>]+>', '', text)))
        return f'<h2 id="{hid}">{text}</h2>' if not idm else m.group(0)
    body = re.sub(r'<h2([^>]*)>(.*?)</h2>', fix, body)
    if len(items) < 3:
        return body
    toc = '<aside class="toc"><b>On this page</b>' + "".join(f'<a href="#{i}">{t}</a>' for i, t in items) + '</aside>'
    return body.replace('<div class="wrap"><div class="prose">', '<div class="wrap doc">' + toc + '<div class="prose">', 1)


def page(path, title, desc, body, schema=""):
    nav = "".join(f'<a href="{h}"' + (' class="on"' if path.startswith(h) else '') + f'>{t}</a>' for h, t in NAV)
    mnav = "".join(f'<a href="{h}">{t}</a>' for h, t in NAV)
    body = add_toc(body)
    return f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{e(title)}</title>
<meta name="description" content="{e(desc)}">
<link rel="canonical" href="{SITE}{path}">
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/assets/site.css?v=4">
<meta property="og:title" content="{e(title)}">
<meta property="og:description" content="{e(desc)}">
<meta property="og:url" content="{SITE}{path}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Adzvio">
{schema}
</head>
<body>
<header class="top"><div class="wrap">
  <a class="logo" href="/" aria-label="Adzvio home">{LOGO}Adzvio</a>
  <nav class="nav" aria-label="Main">{nav}</nav>
  <div class="nav-cta"><a class="link-login" href="{APP}/a/login.php">Log in</a><a class="btn btn-dark" href="{APP}/a/register.php">Start free</a></div>
  <details class="menu"><summary aria-label="Menu"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg></summary>
    <div class="panel">{mnav}<a href="{APP}/a/login.php">Log in</a><a class="btn btn-dark" href="{APP}/a/register.php">Start free</a></div></details>
</div></header>
<main>
{body}
</main>
<footer>
  <div class="wrap">
    <div class="f-top">
      <div class="f-about"><p>Performance tracking for advertisers, affiliate networks and agencies, with transparent click tracking for Google Ads.</p>
        <p class="co">A product of <b>{CO}</b><br>{{{{ADDRESS}}}}<br><a href="mailto:{{{{EMAIL}}}}">{{{{EMAIL}}}}</a> &middot; {{{{PHONE}}}}</p></div>
      <div><h4>Product</h4><a href="/features/">Features</a><a href="/google-ads-click-tracking/">Google Ads tracking</a><a href="/pricing/">Pricing</a><a href="{APP}/a/register.php">Create account</a></div>
      <div><h4>Resources</h4><a href="/docs/click-tracking/">Click tracking docs</a><a href="/docs/click-tracking/#postback">Postback setup</a><a href="/contact/">Support</a></div>
      <div><h4>Company</h4><a href="/about/">About</a><a href="/contact/">Contact</a><a href="/privacy-policy/">Privacy Policy</a><a href="/terms/">Terms of Service</a></div>
    </div>
    <div class="f-word" aria-hidden="true">adzvio</div>
    <div class="bottom"><span>&copy; {YEAR} {CO}. All rights reserved.</span><span><a href="/privacy-policy/">Privacy</a><a href="/terms/">Terms</a><a href="/google-ads-click-tracking/">Tracking transparency</a></span></div>
  </div>
</footer>
</body>
</html>
"""


def head_block(crumb, h1, sub):
    return f'<div class="page-head"><div class="wrap"><div class="crumbs"><a href="/">Home</a> <span>/</span> {crumb}</div><h1>{h1}</h1><p>{sub}</p></div></div>'



ANATOMY = f'''<div class="anatomy" aria-label="How an Adzvio Google Ads tracking URL is built">
  <div class="bar"><i></i><i></i><i></i><span style="margin-left:6px">Google Ads tracking template</span></div>
  <div class="url"><span class="seg s-host">https://app.adzvio.com/click.php</span>?<span class="seg s-camp">offer_id=1&amp;aff_id=1</span>&amp;<span class="seg s-gclid">sub1={{gclid}}</span>&amp;<span class="seg s-ft">force_transparent=true</span>&amp;<span class="seg s-next">redirection_url={{lpurl}}</span></div>
  <div class="legend">
    <div><span class="k" style="background:#9ED9C4"></span><b>Your campaign</b>Which campaign and account the click belongs to</div>
    <div><span class="k" style="background:#FFD866"></span><b>Google click ID</b>Saved with the click for attribution</div>
    <div><span class="k" style="background:#B9CCFF"></span><b>Transparency switch</b>Always before the next hop</div>
    <div><span class="k" style="background:#0C1F1B"></span><b>Next hop, in plain sight</b>Your ad's Final URL, filled in by Google</div>
  </div>
  <div class="route"><div><b>Ad click</b>Google Ads</div><em>&rarr;</em><div><b>Click recorded</b>app.adzvio.com</div><em>302</em><div><b>Landing page</b>exactly {{lpurl}}</div></div>
</div>'''

FAQ = [
    ("What is Adzvio?", "Adzvio is a performance tracking platform by " + CO + ". It records clicks and conversions for ad and affiliate campaigns, manages publishers and payouts, and gives you real-time reports."),
    ("Does Adzvio work with Google Ads tracking templates?", "Yes. Each campaign gives you a ready tracking template. Google fills in {lpurl} and {gclid}, Adzvio records the click and sends the visitor with one server-side 302 to the exact URL in redirection_url. Only our own click_id is added."),
    ("Will the redirect slow down my landing page?", "The click is written and the visitor is redirected in a single HTTP response. Slow work, such as looking up the visitor's city, happens after the visitor has already left."),
    ("Can I track affiliate networks and publishers too?", "Yes. Add publishers with their own login and links, approve who can run which campaign, receive conversions by server postback, pixel or coupon code, and fire each publisher's postback automatically."),
    ("How do you stop bad traffic?", "You can block IPs and IP ranges, limit clicks per IP, block bots and scripts, set a minimum time between click and conversion, and cap clicks, conversions or payout per day or month. Google Ads transparent clicks are never blocked or sent elsewhere."),
    ("Where is my data stored and who can see it?", "Data is stored on our servers and is visible only to the account that owns the campaign, and to the publisher for their own traffic. See the Privacy Policy for details."),
]

pages = {}

# ------------------------------------------------------------------ home
faq_html = "".join(f"<details><summary>{e(q)}</summary><p>{e(a)}</p></details>" for q, a in FAQ)
faq_schema = '<script type="application/ld+json">' + __import__("json").dumps({
    "@context": "https://schema.org", "@type": "FAQPage",
    "mainEntity": [{"@type": "Question", "name": q, "acceptedAnswer": {"@type": "Answer", "text": a}} for q, a in FAQ]}) + "</script>"
org_schema = '<script type="application/ld+json">' + __import__("json").dumps({
    "@context": "https://schema.org", "@type": "Organization", "name": CO, "brand": "Adzvio", "url": SITE,
    "logo": SITE + "/assets/favicon.svg"}) + "</script>"

MODULES = [
    ('<path d="M4 6h16M4 12h10M4 18h7"/>', "Campaign management", "Create campaigns with payout, revenue, goals, geo and device targeting, start and end dates, and caps.", "/features/#campaigns"),
    ('<path d="M3 20V9M9 20V4M15 20v-8M21 20V12"/>', "Reports and analytics", "Clicks, conversions, revenue and profit by day, campaign, publisher, sub ID, country or device, in real time.", "/features/#reports"),
    ('<circle cx="9" cy="8" r="3"/><path d="M3 20c0-3 3-5 6-5s6 2 6 5"/><path d="M17 8h4M19 6v4"/>', "Publishers and payouts", "Publisher logins, access approval, tracking links, global postbacks, payout statements and invoices.", "/features/#partners"),
    ('<path d="M4 12h5l2-6 2 12 2-6h5"/>', "Automation", "Smart links that rotate offers by weight, country and device, fallback URLs, and imports from affiliate networks.", "/features/#automation"),
    ('<path d="M12 3l8 4v5c0 5-3.4 8.4-8 9.5C7.4 20.4 4 17 4 12V7z"/><path d="M9 12l2 2 4-4"/>', "Fraud prevention", "IP blocking, click limits per IP, bot filtering and conversion rules that reject suspicious leads with a reason.", "/features/#fraud"),
    ('<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 9h10M7 13h6"/>', "Google Ads transparent tracking", "Tracking templates that follow Google's click tracker rules: visible next hop, server-side 302, nothing hidden.", "/google-ads-click-tracking/"),
]
mod_html = "".join(f'<div class="card">{ic(p)}<h3>{t}</h3><p>{d}</p><a class="more" href="{h}">Learn more &rarr;</a></div>' for p, t, d, h in MODULES)

INDUSTRIES = [
    ("E-commerce", "Track sales and order values from ads, affiliates and coupon codes."),
    ("Banking and fintech", "Lead and application tracking with hold periods before payouts."),
    ("Ad networks", "Run publishers, caps, smart links and payouts from one panel."),
    ("Agencies", "One login for many clients, with clean reports per campaign."),
    ("Travel", "Bookings, revenue share payouts and coupon attribution."),
    ("Apps and SaaS", "Sign-ups and paid plans tracked by server postback."),
]
ind_html = "".join(f'<div class="card"><h3 style="margin-top:0">{t}</h3><p>{d}</p></div>' for t, d in INDUSTRIES)

PLANS = [("Free", "0", "10,000", ["All tracking features", "Google Ads transparent tracking", "Unlimited campaigns"], False),
         ("Starter", "999", "100,000", ["Publishers and postbacks", "Pixel and coupon tracking", "Email support"], False),
         ("Growth", "2,999", "10,00,000", ["Smart links and caps", "Anti-fraud rules", "Priority support"], True),
         ("Pro", "7,999", "50,00,000", ["Network API import", "Invoices and payout statements", "Dedicated manager"], False)]


def plans_html(cta=True):
    out = []
    for n, p, c, f, hi in PLANS:
        li = "".join(f"<li>{x}</li>" for x in [c + " clicks a month"] + f)
        price = "&#8377;0<small> /month</small>" if p == "0" else f"&#8377;{p}<small> /month</small>"
        out.append(f'<div class="plan{" hi" if hi else ""}">{"<span class=tag>Most popular</span>" if hi else ""}<h3>{n}</h3><div class="price">{price}</div><ul>{li}</ul>'
                   + (f'<a class="btn {"btn-gold" if hi else "btn-ghost"}" href="{APP}/a/register.php">{"Start free" if p == "0" else "Choose " + n}</a>' if cta else "") + "</div>")
    return '<div class="plans">' + "".join(out) + "</div>"


DASH = '''<div class="window" aria-label="Adzvio dashboard preview">
  <div class="w-bar"><i></i><i></i><i></i><span>app.adzvio.com/dashboard</span></div>
  <div class="w-body">
    <div class="w-side"><b>Adzvio</b><span class="on">Dashboard</span><span>Campaigns</span><span>Reports</span><span>Partners</span><span>Invoices</span><span>Automation</span></div>
    <div class="w-main">
      <div class="w-kpis">
        <div><small>Clicks today</small><b>24,816</b><em class="up">+12%</em></div>
        <div><small>Conversions</small><b>932</b><em class="up">+8%</em></div>
        <div><small>Revenue</small><b>&#8377;74,560</b><em class="up">+15%</em></div>
        <div><small>Profit</small><b>&#8377;27,960</b><em>CR 3.76%</em></div>
      </div>
      <div class="w-chart"><svg viewBox="0 0 600 150" preserveAspectRatio="none" aria-hidden="true">
        <path d="M0 120 C60 112 90 96 140 100 S230 70 280 76 S370 40 420 52 S520 22 600 30 L600 150 L0 150Z" fill="#E1F3EC"/>
        <path d="M0 120 C60 112 90 96 140 100 S230 70 280 76 S370 40 420 52 S520 22 600 30" fill="none" stroke="#0B8A6B" stroke-width="3"/>
        <path d="M0 138 C70 134 110 128 160 129 S250 118 300 120 S390 104 440 108 S530 92 600 96" fill="none" stroke="#F2B705" stroke-width="3"/></svg></div>
      <table class="w-tbl"><tr><th>Campaign</th><th>Clicks</th><th>Conv.</th><th>Status</th></tr>
        <tr><td>Fashion sale</td><td>9,204</td><td>388</td><td><span class="pill">Active</span></td></tr>
        <tr><td>Credit card leads</td><td>6,117</td><td>241</td><td><span class="pill warn">Cap 80%</span></td></tr>
        <tr><td>Travel bookings</td><td>4,880</td><td>173</td><td><span class="pill">Active</span></td></tr></table>
    </div>
  </div>
</div>'''

BENTO = f'''<div class="bento">
  <a class="b b-wide" href="/features/#reports"><span class="b-k">Reports</span><h3>Every click, conversion and rupee, as it happens</h3>
    <p>Group by day, campaign, publisher, sub ID, country or device. Export to CSV.</p>
    <div class="bars" aria-hidden="true"><i style="height:38%"></i><i style="height:52%"></i><i style="height:44%"></i><i style="height:66%"></i><i style="height:58%"></i><i style="height:80%"></i><i style="height:72%"></i><i style="height:92%"></i></div></a>
  <a class="b b-tall b-dark" href="/features/#fraud"><span class="b-k">Fraud prevention</span><h3>Bad traffic stops at the door</h3>
    <ul class="mini"><li>IP and IP-range blocking</li><li>Clicks per IP limits</li><li>Bot and script filtering</li><li>Too-fast conversions rejected</li><li>Every rejection saved with a reason</li></ul></a>
  <a class="b" href="/features/#partners"><span class="b-k">Publishers</span><h3>Their own panel, links and postbacks</h3></a>
  <a class="b" href="/features/#automation"><span class="b-k">Smart links</span><h3>One link, best offer by weight, country and device</h3></a>
  <a class="b b-gold" href="/features/#campaigns"><span class="b-k">Caps and fallback</span><h3>Daily, monthly or lifetime limits per campaign or partner</h3></a>
  <a class="b" href="/features/#partners"><span class="b-k">Invoices</span><h3>Payout statements from approved conversions</h3></a>
  <a class="b" href="/features/#automation"><span class="b-k">Network import</span><h3>Tune, Everflow, Awin and JSON feeds</h3></a>
</div>'''

home = f'''
<section class="hero"><div class="wrap">
  <div class="hero-copy">
    <span class="tag-line"><i></i>Clicks &middot; Conversions &middot; Partners &middot; Payouts</span>
    <h1>The tracking platform that shows its work.</h1>
    <p class="lead">Adzvio records every click and conversion, pays your partners for real results, and sends Google Ads visitors exactly where your ad says, with one visible, server-side redirect.</p>
    <div class="actions"><a class="btn btn-dark" href="{APP}/a/register.php">Start free</a><a class="btn btn-ghost" href="/google-ads-click-tracking/">See how Google Ads tracking works</a></div>
  </div>
  {DASH}
  <p class="hero-foot">Dashboard preview with sample data</p>
</div></section>

<section class="steps-sec"><div class="wrap">
  <div class="split-head"><h2>Live in three steps</h2><p>No SDK, no code on your ad account. Copy a link, paste it, and watch the numbers arrive.</p></div>
  <ol class="steps">
    <li><span>1</span><h3>Create a campaign</h3><p>Add the landing page, payout, revenue and any caps or targeting.</p></li>
    <li><span>2</span><h3>Share the link</h3><p>Paste the tracking template in Google Ads, or give partners their own links and creatives.</p></li>
    <li><span>3</span><h3>Track and pay</h3><p>Conversions come in by postback, pixel or coupon. Approve them and send payout statements.</p></li>
  </ol>
</div></section>

<section class="soft"><div class="wrap">
  <div class="split-head"><h2>Everything a performance team needs</h2><p>Built for advertisers, affiliate networks, media buyers and agencies. <a href="/features/">All features</a></p></div>
  {BENTO}
</div></section>

<section class="gsec"><div class="wrap">
  <div class="g-head"><span class="tag-line light"><i></i>Google Ads</span><h2>Transparent click tracking, by design</h2>
    <p>Built around Google's rules for third-party click trackers. Reviewers and visitors see the same thing: the next hop in plain sight.</p></div>
  {ANATOMY}
  <div class="g-rules">
    <div><b>Visible next hop</b><span>Always in <code>redirection_url</code>, after <code>force_transparent=true</code>.</span></div>
    <div><b>One server-side 302</b><span>No JavaScript, no meta refresh, no other domains.</span></div>
    <div><b>Only our click_id</b><span>No UTM tags or affiliate IDs are added.</span></div>
    <div><b>Fails closed</b><span>Non-HTTPS or private targets get HTTP 400.</span></div>
  </div>
  <p class="g-cta"><a class="btn btn-gold" href="/google-ads-click-tracking/">Read the details and test it live</a></p>
</div></section>

<section><div class="wrap">
  <div class="flow3">
    <div class="node"><small>Advertiser</small><b>Sends conversions</b><span>Postback, pixel or coupon code</span></div>
    <div class="pipe" aria-hidden="true"></div>
    <div class="node hub">{LOGO}<b>Adzvio</b><span>Checks caps, fraud rules and hold periods</span></div>
    <div class="pipe" aria-hidden="true"></div>
    <div class="node"><small>Publisher</small><b>Gets paid for real results</b><span>Instant postback, monthly statement</span></div>
  </div>
  <div class="flow-copy"><h2>Advertisers, partners and you, on the same numbers</h2>
    <p>Every conversion is checked once, by the same rules, and everyone sees the result in their own panel. No spreadsheets to reconcile at the end of the month.</p></div>
</div></section>

<section class="soft"><div class="wrap ind">
  <div class="ind-head"><h2>Made for how your business earns</h2><p>Sales, leads, installs, sign-ups or bookings: one platform, set up for your conversion type.</p></div>
  <dl class="ind-list">{"".join(f"<div><dt>{t}</dt><dd>{d}</dd></div>" for t, d in INDUSTRIES)}</dl>
</div></section>

<section><div class="wrap">
  <div class="split-head"><h2>Pricing that grows with you</h2><p>Every plan includes every feature. Pay for the clicks you track. <a href="/pricing/">Compare plans</a></p></div>
  {plans_html()}
</div></section>

<section class="soft"><div class="wrap faq2">
  <div><h2>Questions, answered</h2><p class="muted" style="margin-top:14px">Still unsure? <a href="/contact/">Talk to us</a>.</p></div>
  <div class="faq">{faq_html}</div>
</div></section>

<section class="final"><div class="wrap">
  <h2>Start tracking in minutes.</h2><p>Create an account, add a campaign and copy one link.</p>
  <div class="actions"><a class="btn btn-gold" href="{APP}/a/register.php">Start free</a><a class="btn btn-line" href="/contact/">Talk to us</a></div>
</div></section>
'''
pages["index.html"] = page("/", "Adzvio | Performance tracking and transparent click tracking for Google Ads",
                           "Adzvio by " + CO + ": track clicks, conversions and partners in real time. Publisher payouts, smart links, fraud rules and Google Ads transparent click tracking.",
                           home, org_schema + faq_schema)

# ------------------------------------------------------------------ features
FEAT = [
    ("campaigns", "Campaign management", '<path d="M4 6h16M4 12h10M4 18h7"/>', [
        ("Flexible campaigns", ["Sale, lead, install, impression or click objectives", "Fixed or revenue-share payouts, any currency", "Campaign URL macros: {click_id}, {pub_id}, {p1}-{p5}, {source}", "Start and end dates, unique-click window"]),
        ("Targeting and limits", ["Country, device and OS rules, checked at conversion", "Caps on clicks, conversions, payout or revenue", "Daily, monthly or lifetime, per campaign or per publisher", "Fallback URL when a campaign can't take the click"]),
        ("Creatives and coupons", ["Banners, HTML and text with the partner's own link inside", "Coupon codes per campaign or per publisher", "Coupon-only conversions, no click needed", "Start and end dates for every code"])]),
    ("reports", "Reports and analytics", '<path d="M3 20V9M9 20V4M15 20v-8M21 20V12"/>', [
        ("Performance", ["Clicks, unique clicks, conversions, CR, revenue, payout, profit", "Group by day, campaign, publisher, sub ID, country, device", "Live click stream on the dashboard", "CSV export"]),
        ("Click and conversion logs", ["Every click with device, OS, browser, location and referrer", "GCLID lookup for Google Ads clicks", "Conversion status with the reason for each rejection", "Incoming and outgoing postback logs"]),
        ("Your dashboard, your way", ["Turn widgets on or off and reorder them", "Alerts for failed postbacks and pending requests", "Dark mode", "Search everything with Ctrl+K"])]),
    ("partners", "Publishers and payouts", '<circle cx="9" cy="8" r="3"/><path d="M3 20c0-3 3-5 6-5s6 2 6 5"/>', [
        ("Publisher panel", ["Own login with their campaigns, links and reports", "Request access, with terms they must accept", "Ready Google Ads template and creatives", "Their own postback with a test button"]),
        ("Conversions", ["Server-to-server postback with a private token", "Image and iframe pixel", "Hold period before approval", "Duplicate order protection"]),
        ("Payments", ["Payout statements from approved conversions", "Advertiser invoices with tax", "Bonus and deduction lines", "Print or save as PDF"])]),
    ("automation", "Automation", '<path d="M4 12h5l2-6 2 12 2-6h5"/>', [
        ("Smart links", ["One link, many campaigns", "Weights, countries and devices per campaign", "Skips paused, capped or unapproved campaigns", "Fallback when nothing matches"]),
        ("Network API import", ["Tune / HasOffers, Everflow and Awin", "Any JSON offer feed with field mapping", "Preview before import", "Payout updates on re-import"]),
        ("Fallback and routing", ["Fallback URL per campaign or for the account", "Every blocked click logged with its reason", "Google Ads transparent clicks never rerouted", "Macros work in fallback URLs"])]),
    ("fraud", "Fraud prevention", '<path d="M12 3l8 4v5c0 5-3.4 8.4-8 9.5C7.4 20.4 4 17 4 12V7z"/>', [
        ("Click rules", ["Block single IPs or whole ranges", "Limit clicks per IP per day", "Block bots, scripts and headless browsers", "Block clicks with no user agent"]),
        ("Conversion rules", ["Minimum time between click and conversion", "Limit conversions per IP per day", "Reject conversions from blocked clicks", "Every rejection saved with its reason"]),
        ("Visibility", ["Blocked clicks by reason, last 7 days", "Rejected conversions list", "IP report for repeat clickers", "Bot vs real click counts"])]),
]
fhtml = ""
for anchor, title, icon, groups in FEAT:
    cards = "".join(f'<div class="card"><h3 style="margin-top:0">{g}</h3><ul>{"".join("<li>" + e(x) + "</li>" for x in items)}</ul></div>' for g, items in groups)
    fhtml += f'<section id="{anchor}" style="padding:56px 0"><div class="wrap"><div style="display:flex;gap:16px;align-items:center;margin-bottom:26px">{ic(icon)}<h2 style="font-size:30px">{title}</h2></div><div class="grid g3">{cards}</div></div></section>'
pages["features/index.html"] = page("/features/", "Features | Adzvio",
    "Campaign management, real-time reports, publisher panel, postbacks, smart links, caps, fraud rules, creatives, coupons, invoices and network API import.",
    head_block("Features", "Everything you need to run performance campaigns", "Built for advertisers, affiliate networks and agencies that pay for results.") + fhtml +
    f'<section class="final"><div class="wrap"><h2>See it with your own campaigns.</h2><p>The free plan includes every feature.</p><div class="actions"><a class="btn btn-gold" href="{APP}/a/register.php">Start free</a></div></div></section>')

# ------------------------------------------------------------------ Google Ads compliance page (for reviewers)
gads = head_block("Google Ads tracking", "Transparent click tracking for Google Ads",
                  "How Adzvio handles clicks from Google Ads tracking templates, in line with Google's transparent click tracker guidelines. You can test every rule below on our live tracker.") + f'''
<div class="wrap"><div class="prose">
<div class="callout"><b>Who runs this tracker:</b> Adzvio is a product of {CO}, which owns and operates the domains <code>adzvio.com</code> and <code>app.adzvio.com</code>. All Google Ads clicks are handled on <code>app.adzvio.com</code> only.</div>

<h2>Tracking template format</h2>
<pre><code>{e(EX_TEMPLATE)}</code></pre>
<table><thead><tr><th>Parameter</th><th>Purpose</th></tr></thead><tbody>
<tr><td><code>offer_id</code>, <code>aff_id</code></td><td>Which campaign and account the click belongs to. Read by the tracker, not passed on.</td></tr>
<tr><td><code>sub1={{gclid}}</code></td><td>The Google click ID, saved with the click. Not passed on.</td></tr>
<tr><td><code>force_transparent=true</code></td><td>Tells the tracker to honor the transparency parameter. Always placed before it.</td></tr>
<tr><td><code>redirection_url={{lpurl}}</code></td><td>The transparency parameter: the next hop. Google fills it with the ad's Final URL.</td></tr>
</tbody></table>

<h2>How a click is handled</h2>
<ol>
<li>Google sends the visitor to <code>app.adzvio.com/click.php</code> with the expanded template.</li>
<li>The server reads <code>redirection_url</code> and validates it: it must be an absolute <code>https://</code> URL, and its host must not resolve to a private, local or cloud-metadata address.</li>
<li>The click is recorded with the campaign, the GCLID and a new <code>click_id</code>.</li>
<li>The server answers with one <b>HTTP 302</b> whose <code>Location</code> is exactly the <code>redirection_url</code> value, plus our own <code>click_id</code> parameter.</li>
</ol>

<h2>Our rules</h2>
<ul class="check" style="margin:18px 0">
<li><b>The next hop is always visible.</b> We follow only the <code>redirection_url</code> value, never a destination stored on our side.</li>
<li><b>Server-side redirect only.</b> No JavaScript, meta refresh, interstitial or extra hop through another domain or subdomain.</li>
<li><b>Only non-foreign parameters are added.</b> The only parameter we add is our own <code>click_id</code> (a 38-character ID). UTM tags, affiliate IDs and other foreign parameters are never added; if needed they must already be inside the Final URL.</li>
<li><b>Invalid targets fail closed.</b> A missing, non-HTTPS or unsafe <code>redirection_url</code> gets HTTP 400. There is no fallback page.</li>
<li><b>Every path is transparent.</b> Paused campaigns, unknown campaign IDs, caps, fallback URLs and fraud rules apply only to non-Google links. A Google Ads click with <code>force_transparent=true</code> always goes to its <code>redirection_url</code>.</li>
<li><b>No cloaking.</b> Everyone, including ad reviewers, is sent to the same destination. Our <a href="/terms/">Terms</a> forbid customers from cloaking or breaking ad platform policies.</li>
</ul>

<h2 id="test">Test it yourself</h2>
<p>These links hit the live tracker.</p>
<div class="test">
<a href="{e(EX_LIVE)}" rel="nofollow"><b>Valid click: expect HTTP 302 to https://adzvio.com/?utm_source=google&amp;click_id=…</b>{e(EX_LIVE)}</a>
<a href="{e(EX_BAD)}" rel="nofollow"><b>Unsafe target (private address): expect HTTP 400</b>{e(EX_BAD)}</a>
</div>
<p>From a terminal:</p>
<pre><code>curl -sI "{e(EX_LIVE)}" | grep -iE "HTTP/|location"</code></pre>

<h2>Parameters we add</h2>
<table><thead><tr><th>Parameter</th><th>Example</th><th>Why</th></tr></thead><tbody>
<tr><td><code>click_id</code></td><td><code>Gfi6ibpK19NVGlVNvZ7rs8DZhS5f8S06keiAi7</code></td><td>Our own click reference, so the advertiser can report a conversion back to us.</td></tr>
</tbody></table>
<p>We will tell Google before we add any other non-foreign parameter.</p>

<h2>Contact</h2>
<p>Questions about our tracking, from Google or advertisers: <a href="mailto:{{{{EMAIL}}}}">{{{{EMAIL}}}}</a> &middot; {CO}, {{{{ADDRESS}}}}</p>
</div></div>'''
pages["google-ads-click-tracking/index.html"] = page("/google-ads-click-tracking/", "Google Ads transparent click tracking | Adzvio",
    "How Adzvio handles Google Ads clicks: visible redirection_url, force_transparent=true, server-side 302, only click_id added, HTTP 400 for invalid targets. Test it live.", gads)

# ------------------------------------------------------------------ docs
docs = head_block('<a href="/docs/click-tracking/">Docs</a> / Click tracking', "Click tracking: URL format",
                  "Tracking links, Google Ads tracking templates, postbacks and pixels.") + f'''
<div class="wrap"><div class="prose">
<p>Tracking domain: <code>app.adzvio.com</code>. Your dashboard builds every link for you; this page explains the format.</p>
<h2 id="google">1. Google Ads tracking template</h2>
<pre><code>{APP}/click.php?offer_id={{ID}}&amp;aff_id={{UID}}&amp;sub1={{gclid}}&amp;force_transparent=true&amp;redirection_url={{lpurl}}</code></pre>
<p>Paste it in Google Ads at account, campaign or ad group level (Tracking template). <code>{{ID}}</code> is your campaign ID and <code>{{UID}}</code> your account ID. Google expands <code>{{gclid}}</code> and <code>{{lpurl}}</code>. The visitor lands on the ad's Final URL with <code>click_id</code> added. See <a href="/google-ads-click-tracking/">Google Ads tracking</a> for the full rules.</p>

<h2 id="links">2. Partner and campaign links</h2>
<pre><code>{APP}/click.php?offer_id={{ID}}&amp;aff_id={{UID}}&amp;pub_id={{PUB}}&amp;p1={{your_click_id}}&amp;source={{sub_id}}</code></pre>
<table><thead><tr><th>Parameter</th><th>Meaning</th></tr></thead><tbody>
<tr><td><code>pub_id</code></td><td>Publisher ID, so the click is credited to them.</td></tr>
<tr><td><code>p1</code> to <code>p5</code></td><td>Your sub IDs. <code>p1</code> is usually the publisher's own click ID and is sent back in their postback.</td></tr>
<tr><td><code>source</code></td><td>Sub-source, such as a channel or placement.</td></tr>
</tbody></table>
<p>These links go to the campaign URL set in the dashboard. Macros in that URL are replaced: <code>{{click_id}}</code>, <code>{{pub_id}}</code>, <code>{{campaign_id}}</code>, <code>{{p1}}</code>–<code>{{p5}}</code>, <code>{{source}}</code>, <code>{{gclid}}</code>. If the campaign URL has no <code>{{click_id}}</code>, we add <code>click_id=…</code> at the end. Each macro needs a parameter name, for example <code>sub1={{p1}}</code>.</p>

<h2 id="postback">3. Conversion postback (server to server)</h2>
<pre><code>{APP}/postback.php?token=YOUR_TOKEN&amp;click_id={{click_id}}&amp;payout={{payout}}&amp;txn_id={{order_id}}</code></pre>
<p>Optional: <code>sale_amount</code>, <code>status</code> (approved, pending, rejected), <code>currency</code>, <code>goal</code>. Your token is in the dashboard under Postback &amp; pixel. A repeated <code>txn_id</code> returns <code>DUPLICATE</code>.</p>
<h3>Networks that only pass the Google click ID</h3>
<p>If a network gets <code>uid={{gclid}}</code> (or a similar sub ID) instead of our click ID, send it back as <code>gclid</code>. The latest click with that GCLID is used. Add <code>campaign_id</code> to limit the match to one campaign.</p>
<pre><code>{APP}/postback.php?token=YOUR_TOKEN&amp;gclid={{uid}}&amp;txn_id={{order_id}}&amp;payout={{commission}}</code></pre>
<h3>Coupon conversions</h3>
<pre><code>{APP}/postback.php?token=YOUR_TOKEN&amp;campaign_id={{ID}}&amp;coupon={{code}}&amp;txn_id={{order_id}}</code></pre>

<h2 id="pixel">4. Pixel</h2>
<pre><code>&lt;img src="{APP}/pixel.php?campaign_id={{ID}}&amp;txn_id={{order_id}}" width="1" height="1" alt=""&gt;</code></pre>
<p>Place it on the thank-you page. It matches the visitor to their click with a first-party cookie on <code>app.adzvio.com</code>.</p>

<h2 id="validation">5. Validation and errors</h2>
<table><thead><tr><th>Case</th><th>Response</th></tr></thead><tbody>
<tr><td>Google Ads link with invalid or unsafe <code>redirection_url</code></td><td>HTTP 400</td></tr>
<tr><td>Unknown campaign on a normal link</td><td>HTTP 404</td></tr>
<tr><td>Paused campaign, full cap, unapproved publisher, blocked traffic</td><td>302 to your fallback URL, or 403/404 if none is set</td></tr>
<tr><td>Postback with wrong token / unknown click</td><td>401 / 404</td></tr>
</tbody></table>
<div class="callout">Questions about integration? Email <a href="mailto:{{{{EMAIL}}}}">{{{{EMAIL}}}}</a>.</div>
</div></div>'''
pages["docs/click-tracking/index.html"] = page("/docs/click-tracking/", "Click tracking URL format | Adzvio Docs",
    "Adzvio tracking link and Google Ads tracking template format, partner links, macros, conversion postback, coupon postback, pixel and error codes.", docs)

# ------------------------------------------------------------------ pricing
pfaq = [("Is GST included?", "No. Prices are in Indian rupees and 18% GST is added on the invoice."),
        ("What counts as a click?", "Every click recorded on your campaigns in a month. Clicks blocked by your fraud rules are not counted."),
        ("What happens if I go over my plan?", "Tracking keeps running so your ads are never affected. We will let you know and help you move to the right plan."),
        ("Can I change plans later?", "Yes, at any time. Contact us and we will switch your plan.")]
pricing = head_block("Pricing", "Pricing", "Every plan includes all tracking features. Pick a plan by the clicks you track each month.") + f'''
<section style="padding-top:56px"><div class="wrap">{plans_html()}
<p class="muted" style="text-align:center;margin-top:18px;font-size:14px">Prices per month in Indian rupees, GST extra. Need more than 50 lakh clicks? <a href="/contact/">Talk to us</a>.</p></div></section>
<section class="soft"><div class="wrap"><div class="sec-head center"><h2>Pricing questions</h2></div><div class="faq">{"".join(f"<details><summary>{e(q)}</summary><p>{e(a)}</p></details>" for q, a in pfaq)}</div></div></section>'''
pages["pricing/index.html"] = page("/pricing/", "Pricing | Adzvio", "Adzvio plans: Free, Starter, Growth and Pro. All tracking features on every plan. Prices in INR.", pricing)

# ------------------------------------------------------------------ about
about = head_block("About", "About Adzvio", "Performance tracking built in India for advertisers, networks and agencies.") + f'''
<div class="wrap"><div class="prose">
<p>Adzvio is a performance tracking platform made by <b>{CO}</b>, a performance marketing and web development company based in India. We started it because we run paid and affiliate campaigns ourselves and needed tracking that is fast, honest about every redirect, and simple enough for the whole team.</p>
<h2>What we believe</h2>
<ul>
<li><b>Transparency first.</b> Every redirect we make is visible in the URL. We never cloak and we never add foreign parameters.</li>
<li><b>Data you can trust.</b> Every rejected click or conversion is saved with the reason, so you can see why a number changed.</li>
<li><b>Simple to use.</b> Clear menus, plain language and links that are ready to copy.</li>
</ul>
<h2>Company details</h2>
<table><tbody>
<tr><th>Company</th><td>{CO}</td></tr>
<tr><th>Product</th><td>Adzvio</td></tr>
<tr><th>Domains</th><td><code>adzvio.com</code> (website), <code>app.adzvio.com</code> (dashboard and click tracker)</td></tr>
<tr><th>Address</th><td>{{{{ADDRESS}}}}</td></tr>
<tr><th>Email</th><td><a href="mailto:{{{{EMAIL}}}}">{{{{EMAIL}}}}</a></td></tr>
<tr><th>Phone</th><td>{{{{PHONE}}}}</td></tr>
</tbody></table>
</div></div>'''
pages["about/index.html"] = page("/about/", "About | Adzvio by " + CO, "Adzvio is a performance tracking platform by " + CO + ", India.", about)

# ------------------------------------------------------------------ contact
def ccard(icon, t, body):
    return f'<div class="card">{ic(icon)}<h3>{t}</h3><p>{body}</p></div>'
contact = head_block("Contact", "Contact us", "Questions about tracking, plans or your account. We reply within one business day.") + '<div class="wrap"><div class="contact-grid">' + \
    ccard('<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>', "Email", '<a href="mailto:{{EMAIL}}">{{EMAIL}}</a><br>Support, sales and Google Ads tracking questions') + \
    ccard('<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>', "Phone", '{{PHONE}}<br>Monday to Saturday, 10:00 to 18:00 IST') + \
    ccard('<path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>', "Office", CO + '<br>{{ADDRESS}}') + '</div></div>'
pages["contact/index.html"] = page("/contact/", "Contact | Adzvio", "Contact Adzvio (" + CO + ") by email or phone.", contact)

# ------------------------------------------------------------------ privacy
privacy = head_block("Privacy Policy", "Privacy Policy", "Last updated: " + UPDATED) + f'''
<div class="wrap"><div class="prose">
<p>This Privacy Policy explains how {CO} ("we", "us"), the operator of Adzvio (adzvio.com and app.adzvio.com), collects, uses and protects information.</p>
<h2>1. Who we are</h2>
<p>{CO}, {{{{ADDRESS}}}}. Email: <a href="mailto:{{{{EMAIL}}}}">{{{{EMAIL}}}}</a>.</p>
<p>For our customers' ad clicks and conversions we act as a data processor: we process that data on behalf of the advertiser, network or publisher who created the tracking link. For our own account holders and website visitors we act as the data controller.</p>
<h2>2. Information we collect</h2>
<h3>Account holders and publishers</h3>
<ul><li>Name, email address, company, login credentials (passwords stored as hashes).</li><li>Campaign settings, tracking links, postback URLs, coupon codes, creatives and invoice details you add.</li><li>Login and activity records for security.</li></ul>
<h3>People who click a tracking link</h3>
<ul>
<li>IP address and approximate location (city, region, country) derived from it.</li>
<li>Browser user agent, device type, operating system, language and referrer.</li>
<li>Click identifiers and campaign parameters in the link, such as the Google click ID (GCLID), campaign, sub IDs and UTM values.</li>
<li>Time of the click and the destination URL.</li>
</ul>
<h3>Conversions</h3>
<p>When an advertiser reports a conversion, we receive the click reference and order details they send, such as order ID, amount, status and coupon code. We do not ask for or store names, emails, phone numbers or payment details of the people who buy.</p>
<h3>Cookies</h3>
<p>When a tracking link is clicked, we set one first-party cookie on <code>app.adzvio.com</code> that holds the click reference for up to 30 days. It is used only to match pixel conversions to the right click. Our dashboard uses a session cookie to keep you logged in. We do not use advertising cookies on our website.</p>
<h2>3. How we use information</h2>
<ul>
<li>To redirect visitors to the destination in the tracking link and record the click.</li>
<li>To attribute conversions, pay publishers and give our customers reports, fraud checks and invoices.</li>
<li>To operate, secure and improve the service and support our customers.</li>
<li>To meet legal obligations.</li>
</ul>
<p>We do not sell personal data and we do not use click data for our own advertising.</p>
<h2>4. Legal bases</h2>
<p>We process account data to perform our contract with you, and click and conversion data on the basis of our customers' legitimate interest in measuring their advertising, under their instructions. Our customers are responsible for informing their visitors and for any consent their laws require.</p>
<h2>5. Sharing</h2>
<ul>
<li><b>Our customers</b>: click and conversion data is available to the account that owns the campaign, and to a publisher for their own traffic.</li>
<li><b>Postbacks</b>: when a customer or publisher sets up a postback URL, we send the conversion details they chose to that URL.</li>
<li><b>Service providers</b>: hosting, IP geolocation and email providers that help us run the service, under confidentiality obligations.</li>
<li><b>Legal</b>: when required by law or to protect our rights and users.</li>
</ul>
<h2>6. Retention</h2>
<p>Click and conversion records are kept while the customer account is active, or until the customer deletes them. Account data is deleted within 90 days of account closure, except where the law requires us to keep it (for example, invoices).</p>
<h2>7. Security</h2>
<p>All traffic uses HTTPS. Redirect targets are validated and private network addresses are blocked. Access to data is limited to the account that owns it and to authorised staff. Passwords are stored as hashes and API keys are never shown in full.</p>
<h2>8. Your rights</h2>
<p>You may ask to access, correct or delete your personal data, or object to its processing, by emailing <a href="mailto:{{{{EMAIL}}}}">{{{{EMAIL}}}}</a>. If your data was collected through a customer's tracking link, we will pass your request to that customer. Residents of India may exercise their rights under the Digital Personal Data Protection Act, 2023, and EU/UK residents under the GDPR, including the right to complain to a supervisory authority.</p>
<h2>9. International transfers</h2>
<p>Data may be processed in India and in other countries where our providers operate, with appropriate safeguards where required.</p>
<h2>10. Children</h2>
<p>Adzvio is a business service and is not directed to anyone under 18.</p>
<h2>11. Changes</h2>
<p>We may update this policy. The "Last updated" date shows the latest version.</p>
<h2>12. Contact and grievance officer</h2>
<p>{CO}, {{{{ADDRESS}}}}<br>Email: <a href="mailto:{{{{EMAIL}}}}">{{{{EMAIL}}}}</a> &middot; Phone: {{{{PHONE}}}}</p>
</div></div>'''
pages["privacy-policy/index.html"] = page("/privacy-policy/", "Privacy Policy | Adzvio", "How Adzvio (" + CO + ") collects, uses and protects data.", privacy)

terms = head_block("Terms of Service", "Terms of Service", "Last updated: " + UPDATED) + f'''
<div class="wrap"><div class="prose">
<p>These Terms govern your use of Adzvio, provided by {CO} ("we", "us"). By creating an account or using the service you agree to these Terms.</p>
<h2>1. The service</h2><p>Adzvio provides tracking links, redirects, conversion tracking, partner management, reports and related tools. We may change or improve features over time.</p>
<h2>2. Your account</h2><p>You must give accurate information, keep your login details secure and are responsible for activity under your account, including your team members and publishers you invite. You must be at least 18 and able to enter a contract.</p>
<h2>3. Acceptable use</h2>
<p>You must not use Adzvio to:</p>
<ul>
<li>send people to malware, phishing, scams, illegal products or content that breaks the law;</li>
<li>show different destinations to ad platform reviewers and to users (cloaking), or otherwise break the policies of Google Ads or any other ad platform;</li>
<li>generate fake, automated or fraudulent clicks or conversions;</li>
<li>attack, overload or try to get around the security of the service.</li>
</ul>
<p>We may suspend or close accounts that break these rules, without notice where needed to protect users or the service.</p>
<h2>4. Your data</h2><p>You own the campaign, click and conversion data in your account. You instruct us to process it to provide the service, as described in our <a href="/privacy-policy/">Privacy Policy</a>. You are responsible for giving any notices and getting any consents your visitors' laws require.</p>
<h2>5. Publishers and payouts</h2><p>Payout statements and invoices are generated from the data in your account. Payments between you and your publishers or advertisers are your responsibility; we are not a party to them.</p>
<h2>6. Fees</h2><p>Paid plans are billed as shown on our <a href="/pricing/">pricing page</a> or in your account. GST is added where applicable. If you exceed your plan, tracking continues and we may ask you to move to a suitable plan.</p>
<h2>7. Availability</h2><p>We aim for high availability but do not guarantee the service will be uninterrupted or error-free.</p>
<h2>8. Liability</h2><p>To the extent permitted by law, the service is provided "as is", and we are not liable for indirect or consequential losses, lost profits or lost data. Our total liability is limited to the amount you paid us in the 12 months before the claim.</p>
<h2>9. Termination</h2><p>You may stop using the service at any time. We may end or suspend access for breach of these Terms.</p>
<h2>10. Governing law</h2><p>These Terms are governed by the laws of India. Courts in Uttar Pradesh, India have jurisdiction.</p>
<h2>11. Contact</h2><p>{CO}, {{{{ADDRESS}}}} &middot; <a href="mailto:{{{{EMAIL}}}}">{{{{EMAIL}}}}</a></p>
</div></div>'''
pages["terms/index.html"] = page("/terms/", "Terms of Service | Adzvio", "Terms for using Adzvio, provided by " + CO + ".", terms)

pages["404.html"] = page("/404", "Page not found | Adzvio", "This page does not exist.",
    '<section><div class="wrap" style="text-align:center"><h1>Page not found</h1><p class="lead" style="margin:16px auto 28px">The page you asked for doesn\'t exist or has moved.</p><a class="btn btn-primary" href="/">Go to the home page</a></div></section>')

# ------------------------------------------------------------------ write
for rel, content in pages.items():
    p = os.path.join(ROOT, rel)
    os.makedirs(os.path.dirname(p), exist_ok=True)
    with open(p, "w") as f:
        f.write(content)
urls = ["/", "/features/", "/google-ads-click-tracking/", "/pricing/", "/docs/click-tracking/", "/about/", "/contact/", "/privacy-policy/", "/terms/"]
with open(os.path.join(ROOT, "sitemap.xml"), "w") as f:
    f.write('<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' +
            "".join(f"  <url><loc>{SITE}{u}</loc><lastmod>2026-11-30</lastmod></url>\n" for u in urls) + "</urlset>\n")
with open(os.path.join(ROOT, "robots.txt"), "w") as f:
    f.write("User-agent: *\nAllow: /\nSitemap: " + SITE + "/sitemap.xml\n")
with open(os.path.join(ROOT, "assets", "favicon.svg"), "w") as f:
    f.write(LOGO.replace('aria-hidden="true"', 'xmlns="http://www.w3.org/2000/svg"'))
print("built", len(pages), "pages into", os.path.normpath(ROOT))
