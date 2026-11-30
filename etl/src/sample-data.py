# data.py -- raw, messy sample data for the BAM deal-to-cash pipeline (50 records per table)
import os
import random
from datetime import date, timedelta

import pandas as pd

random.seed(7)
N = 50
ITEMS = {"Laptop 14in i5": 38000, "Laptop 15in i7": 52000, "Inkjet Printer": 6500, "Toner Cartridge": 2300,
         "Wireless Mouse": 450, "24in Monitor": 7800, "UPS 650VA": 3200, "Router AC1200": 2900}
MODES, TERMS = ["Cash", "Check", "Bank Transfer"], ["COD", "Net 15", "Net 30", "Net 60"]
TAX = {"INC": 0, "INC+EWT2": .02, "ZERO": 0, "EXEMPT": 0}


# ---- ways to make a value dirty ----
def typo(s):
    i = random.randrange(1, max(2, len(s) - 2))
    return s[:i] + s[i + 1:i + 2] + s[i] + s[i + 2:] if len(s) > 3 else s

def text(s): return random.choice([s.lower(), s.upper(), f"  {s} ", typo(s)])
def blank():  return random.choice(["", "N/A", "null", "-", None])
def money(x): return random.choice([f"{x:.2f}", f"\u20b1{x:,.2f}", f"{x:,.0f}", f"PHP {x:,.2f}"])
def when(d):  return d.strftime(random.choice(["%Y-%m-%d", "%d/%m/%Y", "%b %d, %Y", "%d-%b-%y"]))
def mess(v, fn=text, p=.25):  # ~8% blank, ~17% messy, rest untouched
    r = random.random()
    return blank() if r < .08 else fn(v) if r < p else v


R = {k: [] for k in ["deals", "reviews", "purchase_orders", "receiving_reports",
                     "invoices", "deliveries", "payments"]}
for i in range(N):
    n = 1001 + i
    name, price = random.choice(list(ITEMS.items()))
    qty = random.randint(1, 10)
    total = qty * price * random.choice([1] * 9 + [1.2])            # ~10% totals don't add up
    shown_qty = random.choice([str(qty)] * 14 + ["two", "0", "-2"])  # bad quantities
    free = random.choice([f"{shown_qty} pcs {name} @ {price}", f"{name} x{shown_qty} @ P{price:,}",
                          f"{shown_qty}x {name} ({price} each)", f"{name} - {shown_qty} units"])
    did = f"D-{n}" if random.random() > .06 else f"D-{n + 9000}"      # ~6% orphan links
    mode, terms, tax = random.choice(MODES), random.choice(TERMS), random.choice(list(TAX))
    d0 = date(2026, 9, 1) + timedelta(days=random.randint(0, 60))
    wh = round(total / 1.12 * TAX[tax], 2)
    paid = round(total * random.choice([1, 1, .5, 0]), 2)

    R["deals"].append(dict(dealId=f"D-{n}", orderNumber=mess(f"ORD-2026-{n}"), clientId=mess(f"C{random.randint(1, 6):03d}"),
                           items=mess(free, p=.1), status=mess(random.choice(["Agreed"] * 4 + ["Negotiation"]))))
    R["reviews"].append(dict(dealId=did, terms=mess(terms), paymentMode=mess(mode), taxProfile=mess(tax),
                             total=mess(total, money), validatedBy=mess("U-DON"), approvedBy=mess("U-KAI", p=.4)))
    R["purchase_orders"].append(dict(poNumber=f"PO-2026-{n}", dealId=did, supplierId=mess(f"S-00{random.randint(1, 3)}"),
                                     items=mess(free, p=.1), sourceType=mess(random.choice(["Customer Order", "Restock", "Reserved"])),
                                     status=mess(random.choice(["Generated", "Received", "Partially Received"])),
                                     longDescription=mess(name)))
    R["receiving_reports"].append(dict(rrNumber=f"RR-2026-{n}", poNumber=f"PO-2026-{n}", drNumber=mess(f"DR-2026-{n}"),
                                       items=mess(f"{name} x{qty}", p=.1),
                                       serialNumbers=mess(";".join(f"SN{n}{j}" for j in range(qty)), p=.3),
                                       status=mess(random.choice(["Complete", "Partial"])), longDescription=mess(name),
                                       history=mess(f"{when(d0)} received against PO-2026-{n}")))
    R["invoices"].append(dict(invoiceNumber=f"SI-2026-{n}", dealId=did, items=mess(free, p=.1), vatType=mess(tax.split("+")[0]),
                              withholding=mess(wh, money), total=mess(total, money),
                              grossProfit=mess(round(total / 1.12 - qty * price * .85, 2), money)))
    R["deliveries"].append(dict(deliveryId=f"DLV-{n}", invoiceNumber=mess(f"SI-2026-{n}"), scheduleDate=mess(d0, when),
                                slot=mess(random.choice(["AM", "PM"])), address=mess(f"{n} Sample St., Mandaluyong City"),
                                status=mess(random.choice(["Scheduled", "Delivered"]))))
    R["payments"].append(dict(paymentId=f"PAY-{n}", invoiceNumber=mess(f"SI-2026-{n}"), amount=mess(paid, money),
                              method=mess(mode), paidAt=mess(d0 + timedelta(days=7), when), dueDate=mess(d0 + timedelta(days=30), when),
                              has2307=mess(random.choice(["Y", "N"])), paidAmount=mess(paid, money),
                              unpaidAmount=mess(round(total - paid, 2), money), latestPaymentDate=mess(d0 + timedelta(days=7), when),
                              appliedTaxes=mess(wh, money), salesman=mess(random.choice(["S-ANA", "S-BEN"])), creditTerms=mess(terms)))

for rows in R.values():                       # exact duplicate records, then shuffle
    rows += random.sample(rows, 3)
    random.shuffle(rows)


def load():
    return {k: pd.DataFrame(v, dtype=object) for k, v in R.items()}


if __name__ == "__main__":
    os.makedirs("raw_data", exist_ok=True)
    for k, df in load().items():
        df.to_csv(f"raw_data/{k}.csv", index=False)
        print(k, len(df))