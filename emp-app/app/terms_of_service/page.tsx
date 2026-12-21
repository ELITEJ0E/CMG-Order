"use client";

import React from "react";
import { api } from "@/trpc/react";
import { NavbarHeader } from "@/components/layout/NavbarHeader";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { useRouter } from "next/navigation";
import { ChevronLeft } from "lucide-react";

const PublicTermsOfService = () => {
  const { translate } = useTranslation();
  const router = useRouter();

  const {
    data: policyData,
    isLoading,
    error,
  } = api.get.getPolicy.useQuery({
    storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
    policyName: "Terms Of Service",
  });

  return (
    <div className="max-w-md mx-auto bg-secondary h-screen flex flex-col overflow-hidden">
      <header className="bg-tertiary py-4 flex items-center justify-center text-white sticky top-0 z-10">
        <button
          onClick={() => router.back()}
          className="absolute left-4 text-white"
        >
          <ChevronLeft size={24} />
        </button>
        <h1 className="text-lg font-medium">{translate("TermsOfService")}</h1>
      </header>

      <div className="flex-1 bg-white overflow-y-auto px-6 py-4 [&::-webkit-scrollbar]:hidden [-ms-overflow-style:none] [scrollbar-width:none]">
        <h1 className="text-2xl font-semibold text-gray-900 mb-1">
          {policyData?.policy?.policyName ?? "Terms of Service"}
        </h1>

        {isLoading && <p className="text-gray-500 text-sm mt-4">Loading...</p>}

        {error && (
          <div className="text-red-500 text-sm mt-4">
            <p>Failed to load Terms of Service.</p>
            <p className="text-xs">Error: {error.message}</p>
          </div>
        )}

        {policyData?.policy ? (
          <div className="text-sm text-gray-700 mt-6 space-y-4 pb-6">
            <div className="text-xs text-gray-500 mb-2 space-y-1">
              <p>
                Last Modified:{" "}
                {new Date(policyData.policy.updatedAt).toLocaleDateString(
                  "en-US",
                  {
                    year: "numeric",
                    month: "long",
                    day: "numeric",
                  },
                )}
              </p>
            </div>

            <div
              className="prose prose-sm text-gray-700"
              dangerouslySetInnerHTML={{ __html: policyData.policy.content }}
            />
          </div>
        ) : (
          !isLoading &&
          !error && (
            <p className="text-gray-500 text-sm mt-4">
              No Terms of Service content found.
            </p>
          )
        )}
      </div>
    </div>
  );
};

export default PublicTermsOfService;
