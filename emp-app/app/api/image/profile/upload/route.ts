import { type NextRequest } from "next/server";

const API_URL = process.env.NEXT_PUBLIC_API_URL;

export async function POST(request: NextRequest) {
  const formData = await request.formData();

  const file = formData.get("file");

  const apiFormData = new FormData();

  if (file instanceof File) {
    apiFormData.append("file", file);
  }

  const searchParams = request.nextUrl.searchParams;
  const storeBrand = searchParams.get("storeBrand") ?? "";
  const isPublic = searchParams.get("isPublic") ?? "";
  const accountId = searchParams.get("accountId") ?? "";

  const res = await fetch(
    `${API_URL}/Loyalty/account/${accountId}/upload?brandId=${storeBrand}&isPublic=${isPublic}`,
    {
      method: "POST",
      headers: {
        "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
      },
      body: apiFormData,
    }
  );

  return res;
}
