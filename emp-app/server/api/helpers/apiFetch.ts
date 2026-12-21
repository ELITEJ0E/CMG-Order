import { TRPCError } from "@trpc/server";

export async function apiFetch(
  input: RequestInfo | URL,
  init?: RequestInit,
): Promise<Response> {
  const res = await fetch(input, init);

  if (res.status === 401) {
    const body = await res.json().catch(() => ({}) as Record<string, unknown>);
    throw new TRPCError({
      code: "UNAUTHORIZED",
      message:
        (body as { message?: string })?.message ??
        "Account is not authorized",
    });
  }

  // NEW: only throw for actual server-side failures (5xx). A 4xx here is
  // usually an expected business-logic rejection (e.g. "voucher not
  // applicable", validation errors) — the caller has its own success/message
  // shape to parse from the body, so hand the Response back instead of
  // collapsing every non-2xx into a generic INTERNAL_SERVER_ERROR throw.
  if (res.status >= 500) {
    const body = await res.text().catch(() => "");
    throw new TRPCError({
      code: "INTERNAL_SERVER_ERROR",
      message: `Request failed: ${res.status} ${res.statusText}${
        body ? ` - ${body}` : ""
      }`,
    });
  }

  return res;
}