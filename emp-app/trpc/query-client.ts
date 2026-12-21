import {
  defaultShouldDehydrateQuery,
  QueryClient,
  QueryCache,
  MutationCache,
} from "@tanstack/react-query";
import SuperJSON from "superjson";
import { TRPCClientError } from "@trpc/client";
import Cookies from "js-cookie";

function handleAuthError(error: unknown) {
  if (!(error instanceof TRPCClientError)) return;

  console.log(error, "handleAuthError");

  const httpStatus = error.data?.httpStatus as number | undefined;

  console.log(httpStatus, "handleAuthError");

  if (httpStatus === 401) {
    sessionStorage.clear();
    sessionStorage.setItem("accountUnavailable", "1");
    Cookies.remove("accountId");
    Cookies.remove("token");
    Cookies.remove("sessionStart");
    if (typeof window !== "undefined") {
      window.location.href = "/home";
    }
  }
}

export const createQueryClient = () =>
  new QueryClient({
    queryCache: new QueryCache({
      onError: handleAuthError,
    }),
    mutationCache: new MutationCache({
      onError: handleAuthError,
    }),
    defaultOptions: {
      queries: {
        // With SSR, we usually want to set some default staleTime
        // above 0 to avoid refetching immediately on the client
        staleTime: 30 * 1000,
      },
      dehydrate: {
        serializeData: SuperJSON.serialize,
        shouldDehydrateQuery: (query) =>
          defaultShouldDehydrateQuery(query) ||
          query.state.status === "pending",
      },
      hydrate: {
        deserializeData: SuperJSON.deserialize,
      },
    },
  });
