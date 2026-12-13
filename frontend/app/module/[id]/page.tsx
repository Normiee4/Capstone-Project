import { redirect } from "next/navigation"

export default async function ModuleDetailRedirectPage({
  params,
}: {
  params: Promise<{ id: string }>
}) {
  const { id } = await params
  redirect(`/workspace/modules/${encodeURIComponent(id)}`)
}
