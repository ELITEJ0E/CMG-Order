"use client";
import ErrorPage from "@/components/layout/ErrorPage";
import { useRouter } from "next/navigation";

// Error boundaries must be Client Components

export default function NotFound({
  error,
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}) {
  const router = useRouter();
  return (
    // global-error must include html and body tags
    <html>
      <body>
        <ErrorPage
          type="something-went-wrong"
          onRetry={() => router.back()}
          buttonLabel="Go Back"
        />
      </body>
    </html>
  );
}
