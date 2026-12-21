"use client";

import { useState, useMemo, useRef, useEffect, useCallback } from "react";
import { ChevronLeft, Search, X, ChevronDown, ChevronUp } from "lucide-react";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { api } from "@/trpc/react";
import LoadingAnimation from "@/components/loadingAnimation";
import { useRouter } from "next/navigation";

export default function Faq() {
  const [searchTerm, setSearchTerm] = useState("");
  const [currentMatchIndex, setCurrentMatchIndex] = useState(0);
  const [totalMatches, setTotalMatches] = useState(0);
  const contentRef = useRef<HTMLDivElement>(null);
  const { translate } = useTranslation();
  const router = useRouter();

  const {
    data: policyData,
    isLoading,
    error,
  } = api.get.getPolicy.useQuery({
    storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
    policyName: "Frequently Asked Questions",
  });

  const rawHTML = policyData?.policy?.content ?? "";

  const highlightedHTML = useMemo(() => {
    if (!searchTerm.trim() || !rawHTML) return { html: rawHTML, count: 0 };

    const parser = new DOMParser();
    const doc = parser.parseFromString(rawHTML, "text/html");

    const highlightTextNodes = (node: Node) => {
      if (node.nodeType === Node.TEXT_NODE) {
        const text = node.textContent ?? "";
        const regex = new RegExp(
          `(${searchTerm.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")})`,
          "gi",
        );

        if (regex.test(text)) {
          const span = document.createElement("span");
          span.innerHTML = text.replace(
            regex,
            '<mark class="bg-yellow-200 text-black rounded px-0.5 scroll-mt-40" data-search-highlight="true">$1</mark>',
          );
          node.parentNode?.replaceChild(span, node);
        }
      } else if (
        node.nodeType === Node.ELEMENT_NODE &&
        node.nodeName !== "SCRIPT" &&
        node.nodeName !== "STYLE" &&
        node.nodeName !== "MARK"
      ) {
        Array.from(node.childNodes).forEach(highlightTextNodes);
      }
    };

    highlightTextNodes(doc.body);

    const modifiedHTML = doc.body.innerHTML;
    const tempDoc = new DOMParser().parseFromString(modifiedHTML, "text/html");
    const matchCount = tempDoc.querySelectorAll(
      "mark[data-search-highlight]",
    ).length;

    return { html: modifiedHTML, count: matchCount };
  }, [searchTerm, rawHTML]);

  useEffect(() => {
    setTotalMatches(highlightedHTML.count);
    setCurrentMatchIndex(0);
  }, [highlightedHTML.count]);

  const scrollToMatch = useCallback((index: number) => {
    const highlights = contentRef.current?.querySelectorAll(
      "mark[data-search-highlight]",
    );
    if (highlights && highlights.length > 0) {
      const targetIndex = Math.min(Math.max(0, index), highlights.length - 1);
      highlights[targetIndex]?.scrollIntoView({
        behavior: "smooth",
        block: "center",
      });
      setCurrentMatchIndex(targetIndex);

      highlights.forEach((el) =>
        el.classList.remove("ring-2", "ring-tertiary"),
      );
      highlights[targetIndex]?.classList.add("ring-2", "ring-tertiary");
    }
  }, []);

  const goToNextMatch = () => {
    if (totalMatches === 0) return;
    const nextIndex = (currentMatchIndex + 1) % totalMatches;
    scrollToMatch(nextIndex);
  };

  const goToPrevMatch = () => {
    if (totalMatches === 0) return;
    const prevIndex = (currentMatchIndex - 1 + totalMatches) % totalMatches;
    scrollToMatch(prevIndex);
  };

  const handleSearch = (value: string) => {
    setSearchTerm(value);
    if (value.trim()) {
      setTimeout(() => scrollToMatch(0), 150);
    }
  };

  const handleKeyDown = (e: React.KeyboardEvent) => {
    if (e.key === "Enter") {
      e.preventDefault();
      goToNextMatch();
    }
  };

  const lastModifiedDate = policyData?.policy?.updatedAt
    ? new Date(policyData.policy.updatedAt).toLocaleDateString("en-US", {
        year: "numeric",
        month: "long",
        day: "numeric",
      })
    : "";

  return (
    <div className="flex flex-col mx-auto w-full max-w-md h-screen bg-white overflow-hidden">
      <header className="bg-tertiary py-4 flex items-center justify-center text-white sticky top-0 z-20">
        <button
          onClick={() => router.push("/profile")}
          className="absolute left-4 text-white"
        >
          <ChevronLeft size={24} />
        </button>
        <h1 className="text-lg font-medium">{translate("FAQ")}</h1>
      </header>

      <div className="bg-tertiary px-6 py-4 border-b border-gray-100 sticky top-[52px] z-10 shadow-sm">
        <div className="relative">
          <div className="absolute left-4 top-1/2 transform -translate-y-1/2">
            <Search className="w-5 h-5 text-gray-400" />
          </div>
          <input
            type="text"
            placeholder={translate("SearchFAQs")}
            value={searchTerm}
            onChange={(e) => handleSearch(e.target.value)}
            onKeyDown={handleKeyDown}
            className="w-full pl-12 pr-24 py-3 rounded-xl bg-[#F7F7F7] border border-gray-200 text-gray-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary-foreground focus:border-transparent transition-all"
          />
          <div className="absolute right-2 top-1/2 transform -translate-y-1/2 flex items-center gap-1">
            {searchTerm && totalMatches > 0 && (
              <span className="text-xs text-gray-500 mr-1">
                {currentMatchIndex + 1}/{totalMatches}
              </span>
            )}
            {searchTerm && totalMatches > 0 && (
              <>
                <button
                  onClick={goToPrevMatch}
                  className="p-1 text-gray-400 hover:text-gray-600 rounded"
                >
                  <ChevronUp className="size-4" />
                </button>
                <button
                  onClick={goToNextMatch}
                  className="p-1 text-gray-400 hover:text-gray-600 rounded"
                >
                  <ChevronDown className="size-4" />
                </button>
              </>
            )}
            {searchTerm && (
              <button
                onClick={() => setSearchTerm("")}
                className="p-1 text-gray-400 hover:text-gray-600 rounded ml-1"
              >
                <X className="size-5" />
              </button>
            )}
          </div>
        </div>
      </div>

      <div className="flex-1 overflow-y-auto [&::-webkit-scrollbar]:hidden [-ms-overflow-style:none] [scrollbar-width:none]">
        <div className="px-6 py-6">
          {/* <h2 className="font-bold text-xl text-black mb-4">
            {searchTerm
              ? translate("SearchResults")
              : translate("HotQuestions")}
          </h2> */}

          {isLoading && <LoadingAnimation />}

          {error && (
            <div className="bg-white rounded-2xl p-6 shadow-[0_2px_10px_rgba(0,0,0,0.05)] border border-gray-50 text-center text-red-500">
              Failed to load FAQs. Please try again.
            </div>
          )}

          {!isLoading && !error && !rawHTML && (
            <div className="bg-white rounded-2xl p-6 shadow-[0_2px_10px_rgba(0,0,0,0.05)] border border-gray-50 text-center text-gray-500">
              No FAQs available
            </div>
          )}

          {!isLoading &&
            !error &&
            rawHTML &&
            searchTerm &&
            totalMatches === 0 && (
              <div className="bg-white rounded-2xl p-6 shadow-[0_2px_10px_rgba(0,0,0,0.05)] border border-gray-50 text-center text-gray-500">
                No FAQs found for &quot;{searchTerm}&quot;
              </div>
            )}

          {!isLoading && !error && rawHTML && (
            <div className="text-sm text-gray-700 space-y-4 pb-6">
              <div className="text-xs text-gray-500 mb-4">
                <p>Last Modified: {lastModifiedDate}</p>
              </div>

              <div
                ref={contentRef}
                className="prose prose-sm max-w-none text-gray-800 space-y-4
        [&>ul]:list-disc [&>ul]:pl-6 [&>ul>li]:mb-1.5
        [&>ol]:list-decimal [&>ol]:pl-6 [&>ol>li]:mb-1.5
        [&>h1]:text-2xl [&>h1]:font-bold [&>h1]:mb-4 [&>h1]:text-primary-foreground
        [&>h2]:text-xl [&>h2]:font-bold [&>h2]:mt-8 [&>h2]:mb-4 [&>h2]:border-b [&>h2]:border-gray-200 [&>h2]:pb-2
        [&>h3]:text-lg [&>h3]:font-medium [&>h3]:mt-6 [&>h3]:mb-3
        [&>p]:mb-4 [&>p]:leading-relaxed
        [&>p_a]:text-tertiary-foreground [&>p_a]:underline [&>p_a:hover]:opacity-80
        [&>p>strong]:font-bold [&>p>strong]:text-primary-foreground
        [&>.bg-gray-100]:bg-gray-50 [&>.bg-gray-100]:rounded-xl [&>.bg-gray-100]:p-4 [&>.bg-gray-100]:mb-3 [&>.bg-gray-100]:border [&>.bg-gray-100]:border-gray-100
        [&_mark]:bg-yellow-200 [&_mark]:text-black [&_mark]:rounded [&_mark]:px-0.5 [&_mark]:scroll-mt-40
        [&_mark.ring-tertiary]:ring-2 [&_mark.ring-tertiary]:ring-tertiary [&_mark.ring-offset-1]"
                dangerouslySetInnerHTML={{ __html: highlightedHTML.html }}
              />
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
