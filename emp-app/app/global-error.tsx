"use client";
import ErrorPage from "@/components/layout/ErrorPage";

// Error boundaries must be Client Components

export default function GlobalError({
  error,
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}) {
  return (
    // global-error must include html and body tags
    <html>
      <body>
        <ErrorPage type="something-went-wrong" onRetry={() => window.history.back()} />
      </body>
    </html>
  );
}
