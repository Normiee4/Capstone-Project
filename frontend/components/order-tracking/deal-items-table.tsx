"use client"

import { Package } from "lucide-react"
import {
  EmptyState,
  Panel,
  PanelHeader,
} from "@/components/ui/workspace-ui"
import { fmtDec } from "@/lib/workspace/format"
import type { DealItemLine } from "@/lib/order-tracking/types"

export function DealItemsTable({ items }: { items: DealItemLine[] }) {
  return (
    <Panel>
      <PanelHeader
        title="Order items"
        subtitle={`${items.length} line item${items.length === 1 ? "" : "s"}`}
      />
      {items.length === 0 ? (
        <EmptyState
          compact
          icon={<Package className="size-5" />}
          title="No items"
          description="This deal has no line items yet."
        />
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead>
              <tr className="border-b border-border-soft bg-background/40 text-muted-foreground">
                <th className="py-3 pl-6 pr-3 font-semibold">Product</th>
                <th className="px-3 py-3 text-right font-semibold">Qty</th>
                <th className="py-3 pl-3 pr-6 text-right font-semibold">
                  Unit price
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border-soft">
              {items.map((item) => (
                <tr key={item.deal_item_id} className="hover:bg-background/40">
                  <td className="py-3.5 pl-6 pr-3 font-medium text-foreground">
                    {item.product_name}
                  </td>
                  <td className="px-3 py-3.5 text-right font-mono tabular-nums text-foreground-2">
                    {item.quantity}
                  </td>
                  <td className="py-3.5 pl-3 pr-6 text-right font-mono tabular-nums text-foreground-2">
                    ₱{fmtDec(item.unit_price, 2)}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </Panel>
  )
}
