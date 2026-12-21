"use client";

import React from "react";
import { ChevronLeft } from "lucide-react";
import { useRouter } from "next/navigation";
import { api } from "@/trpc/react";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import SubNavBar from "@/app/SubNavBar";

const RefundPolicy = () => {
  const { translate } = useTranslation();
  const router = useRouter();

  const {
    data: policyData,
    isLoading,
    error,
  } = api.get.getPolicy.useQuery({
    storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
    policyName: "Refund Policy",
  });

  return (
    <div className="flex flex-col mx-auto w-full max-w-md h-screen bg-[#F7F7F7] overflow-hidden">
      <header className="bg-tertiary py-4 flex items-center justify-center text-white sticky top-0 z-10">
        <button
          onClick={() => router.push("/profile/settings/policy")}
          className="absolute left-4 text-white"
        >
          <ChevronLeft size={24} />
        </button>
        <h1 className="text-lg font-medium">{translate("RefundPolicy")}</h1>
      </header>

      <div className="flex-1 overflow-y-auto [&::-webkit-scrollbar]:hidden [-ms-overflow-style:none] [scrollbar-width:none]">
        <div className="bg-white px-6 py-6">
          <h1 className="text-2xl font-bold text-black mb-4">
            {policyData?.policy?.policyName ?? "Refund Policy"}
          </h1>

          {isLoading && (
            <div className="bg-white rounded-2xl p-6 shadow-[0_2px_10px_rgba(0,0,0,0.05)] border border-gray-50">
              <p className="text-gray-500 text-center">Loading policy...</p>
            </div>
          )}

          {error && (
            <div className="bg-white rounded-2xl p-6 shadow-[0_2px_10px_rgba(0,0,0,0.05)] border border-gray-50">
              <p className="text-red-500 font-bold">
                Failed to load Refund Policy.
              </p>
              <p className="text-gray-600 text-sm mt-2">
                Error: {error.message}
              </p>
            </div>
          )}

          {policyData?.policy ? (
            <div className="text-sm text-gray-700 space-y-4 pb-6">
              <div className="text-xs text-gray-500 mb-4 space-y-1">
                <p className="font-bold text-black">Last Modified:</p>
                <p>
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
                className="prose prose-sm max-w-none text-gray-800 space-y-4
                  [&>ul]:list-disc [&>ul]:pl-6 [&>ul>li]:mb-1.5
                  [&>ol]:list-decimal [&>ol]:pl-6 [&>ol>li]:mb-1.5
                  [&>h1]:text-2xl [&>h1]:font-bold [&>h1]:mb-4 [&>h1]:text-black
                  [&>h2]:text-xl [&>h2]:font-bold [&>h2]:mt-8 [&>h2]:mb-4 [&>h2]:border-b [&>h2]:border-gray-200 [&>h2]:pb-2
                  [&>h3]:text-lg [&>h3]:font-bold [&>h3]:mt-6 [&>h3]:mb-3
                  [&>p]:mb-4 [&>p]:leading-relaxed
                  [&>p_a]:text-tertiary-foreground [&>p_a]:underline [&>p_a:hover]:opacity-80
                  [&>p>strong]:font-bold [&>p>strong]:text-black"
                dangerouslySetInnerHTML={{
                  __html: policyData?.policy?.content || "",
                }}
              />
            </div>
          ) : (
            !isLoading &&
            !error && (
              <div className="bg-white rounded-2xl p-6 shadow-[0_2px_10px_rgba(0,0,0,0.05)] border border-gray-50">
                <p className="text-gray-500 text-center">
                  No Refund Policy content found.
                </p>
              </div>
            )
          )}
        </div>
      </div>
      <div className="fixed bottom-0 left-0 right-0 max-w-md mx-auto z-50">
        <SubNavBar activePage="Profile" />
      </div>
    </div>
  );
};

export default RefundPolicy;
