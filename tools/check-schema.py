#!/usr/bin/env python3
"""Permanent guard: every product page must carry complete Merchant schema.

Run before every push:  python3 tools/check-schema.py
Exits 1 and lists the missing field if any page is incomplete.
Required on every product/*.html:
  - Product JSON-LD with image
  - offers.image            (Google Merchant listings invalid without it)
  - offers.shippingDetails
  - offers.hasMerchantReturnPolicy
  - og:image meta tag
Never add fake aggregateRating/review to silence warnings.
"""
import glob, json, re, sys, os

ROOT = os.path.join(os.path.dirname(__file__), "..")
pages = sorted(glob.glob(os.path.join(ROOT, "product", "*.html")))
bad = []
for path in pages:
    html = open(path, encoding="utf-8", errors="ignore").read()
    name = os.path.basename(path)
    product = None
    for block in re.findall(r'<script type="application/ld\+json">(.*?)</script>', html, re.S):
        try:
            data = json.loads(block)
        except json.JSONDecodeError:
            bad.append(f"{name}: JSON-LD does not parse")
            continue
        if data.get("@type") == "Product":
            product = data
    if product is None:
        bad.append(f"{name}: no Product JSON-LD")
        continue
    offers = product.get("offers") or {}
    for label, ok in [
        ("Product.image", bool(product.get("image"))),
        ("offers.image", bool(offers.get("image"))),
        ("offers.shippingDetails", bool(offers.get("shippingDetails"))),
        ("offers.hasMerchantReturnPolicy", bool(offers.get("hasMerchantReturnPolicy"))),
        ("og:image", 'property="og:image"' in html),
    ]:
        if not ok:
            bad.append(f"{name}: missing {label}")

print(f"TOTAL {len(pages)} / HO GAYE {len(pages) - len({b.split(':')[0] for b in bad})} / "
      f"REHTE {len({b.split(':')[0] for b in bad})}")
for line in bad:
    print("FAIL", line)
sys.exit(1 if bad else 0)
