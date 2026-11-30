import { cookies } from "next/headers"
import { redirect } from "next/navigation"

export default async function HomePage() {
  const cookieStore = await cookies()
  const hasSession = cookieStore.get("capstone_session")?.value === "1"

  if (hasSession) {
    redirect("/workspace")
  }

  redirect("/login")
}
