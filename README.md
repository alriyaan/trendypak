# TrendyPak

TrendyPak.com storefront — Pakistan dropshipping store (Markaz).
Single-file static site: `index.html` (CSS/JS andar hai).
Categories: Winter Essentials, Home & Kitchen, Beauty, Fashion Accessories, Electronics, Kids & Baby.
Cart + COD checkout form + WhatsApp order.

## Live update ka tareeqa (Safa Studio jaisa)
1. Code yahan GitHub repo `alriyaan/trendypak` mein rehta hai.
2. Hostinger hPanel mein is repo ki Git Deployment lagi hai (public_html, Auto ON).
3. `git push` karte hi Hostinger khud naya code live kar deta hai.

## Product schema rule (permanent, 2026-12-24)
Har naye product page mein lazmi: Product image, offers.image,
offers.shippingDetails, offers.hasMerchantReturnPolicy, og:image.
Push se pehle chalao: `python3 tools/check-schema.py` — fail ho to push nahi.
Fake rating/review kabhi nahi lagana.
