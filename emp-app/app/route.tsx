"use clients";

import { redirect } from "next/navigation";
import { cookies } from "next/headers";

export async function GET(request: Request) {
  const cookieStore = await cookies();
  const account = cookieStore.get("accountId");
  const token = cookieStore.get("token");

  console.log("accountid ", account?.value);
  console.log("token ", token?.value);

  if (account || token) {
    redirect("/home");
  }

  redirect("/home");
}
