import { Panel, PanelHeader } from "@/components/ui/workspace-ui"
import type { DealDetail } from "@/lib/order-tracking/types"

export function ClientDetails({ deal }: { deal: DealDetail }) {
  const rows = [
    ["Client", deal.client.name],
    ["Contact person", deal.client.contact],
    ["Phone", deal.client.phone],
    ["Email", deal.client.email],
    ["Address", deal.client.address],
    ["Sales agent", deal.sales_agent],
  ]

  return (
    <Panel>
      <PanelHeader
        title="Client details"
        subtitle="Copied from the CRM when the deal was imported"
      />
      <dl className="grid gap-x-6 gap-y-4 px-6 py-5 text-sm sm:grid-cols-2">
        {rows.map(([label, value]) => (
          <div key={label} className="min-w-0">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="mt-0.5 wrap-anywhere text-foreground">
              {value ?? "Not provided"}
            </dd>
          </div>
        ))}
      </dl>
    </Panel>
  )
}
