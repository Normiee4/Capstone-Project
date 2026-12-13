import { redirect } from "next/navigation"

export default async function ModuleRecordsRedirectPage({
  params,
}: {
  params: Promise<{ id: string }>
}) {
  const { id } = await params
  redirect(`/workspace/modules/${encodeURIComponent(id)}`)
}
