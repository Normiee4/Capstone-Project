import { cn } from "@/lib/utils"
import type { InvoicePreview, SalesInvoice } from "@/lib/order-tracking/types"
import { fmtDec } from "@/lib/workspace/format"

export function InvoiceAmounts({
  amounts,
}: {
  amounts: SalesInvoice | InvoicePreview
}) {
  const rows: [string, string][] = [
    ["Gross", amounts.gross],
    ["VAT", amounts.vat_amount],
    ["Net of VAT", amounts.net],
    ["Withholding tax (2307)", amounts.withholding_amount],
    ["Amount due", amounts.total],
  ]
  if ("gross_profit" in amounts) {
    rows.push(["Gross profit", amounts.gross_profit])
  }

  return (
    <dl className="rounded-xl border border-border-soft bg-background px-4 py-2 text-sm">
      {rows.map(([label, value]) => (
        <div
          key={label}
          className={cn(
            "flex items-baseline justify-between gap-4 py-1.5",
            label === "Amount due"
              ? "font-semibold text-foreground"
              : "text-foreground-2"
          )}
        >
          <dt>{label}</dt>
          <dd className="font-mono tabular-nums">₱{fmtDec(value, 2)}</dd>
        </div>
      ))}
    </dl>
  )
}
