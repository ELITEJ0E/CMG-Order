"use client";
import React, { use, useEffect, useState, useRef } from "react";
import { Star, ArrowLeft, Camera, ChevronLeft } from "lucide-react";
import { useRouter, useSearchParams } from "next/navigation";
import { cn } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { useTheme } from "@/app/context/ThemeContext";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { TranslationKey } from "@/app/context/LanguageContext/LanguageLabel";
import { useAppContext } from "@/app/context/AppContext";
import { api } from "@/trpc/react";
import { toast } from "sonner";
import { getNoCacheImageUrl } from "@/lib/imageUtils";
import LoadingAnimation from "@/components/loadingAnimation";

type RateOrder = {
  orderRateId: number;
  question: string;
  rateMode: string;
  rateStar: number;
  rateComment: string;
};

type Order = {
  id: string;
  storeID: string;
  restaurant: string;
  point: number;
  total: number;
  date: string;
  time: string;
  status: string;
  isReorderable: boolean;
  type: string;
  sessionID: string;
  totalQty: number;
  subtotal: string;
  serviceTax: string;
  voucherDiscount: string;
  grandTotal: string;
  pointsEarned: number;
  deliveryAddress: string;
  deliveryPostCode: string;
  deliveryLat: string;
  deliveryLon: string;
  isBulkOrder: boolean;
  ratedOrders: RateOrder[];
};

const ReviewPage = () => {
  const [comment, setComment] = useState("");
  const router = useRouter();
  const { translate } = useTranslation();
  const [ratings, setRatings] = useState<Record<number, number>>({});
  const [comments, setComments] = useState<Record<number, string>>({});
  const [order, setOrder] = useState<Order | null>(null);
  const searchParams = useSearchParams();

  const orderId = searchParams.get("orderId");
  const sessionId = searchParams.get("sessionId");
  const utils = api.useUtils();

  const isSubmittingRef = useRef(false);
  const [isSubmitting, setIsSubmitting] = useState(false);

  const { data: submitRatingResponse, isLoading: isSubmitRatingLoading } =
    api.get.getOrderRating.useQuery({
      storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
    });

  const { mutate: submitRating, isPending } = api.post.submitRating.useMutation(
    {
      onSuccess: async (data) => {
        await Promise.all([
          utils.post.getVouchers.invalidate(),
          utils.loyalty.getUserPoints.invalidate(),
        ]);

        if (data.rewards && data.rewards.length > 0) {
          sessionStorage.removeItem("submittedRewards");
          sessionStorage.setItem(
            "submittedRewards",
            JSON.stringify(data.rewards),
          );
          toast.success(translate("RatingSubmitted"));
        }
        // Navigate to the success page
        router.replace("/orders/rate/submit_rate");
      },
      onError: () => {
        isSubmittingRef.current = false;
        toast.error(translate("RatingSubmissionFailed"));
      },
    },
  );

  useEffect(() => {
    const stored = sessionStorage.getItem("rateOrder");
    if (!stored) return;
    try {
      const parsed = JSON.parse(stored) as Order;
      // guard against stale data from a different order
      if (parsed.sessionID && parsed.id) {
        setOrder(parsed);
      }
    } catch {
      // ignore malformed JSON
    }
  }, []);

  // const handleCategoryClick = (category: string) => {
  //   setSelectedCategories((prev) => {
  //     if (prev.includes(category)) {
  //       return prev.filter((c) => c !== category);
  //     }
  //     return [...prev, category];
  //   });
  // };

  // const handleImageSelect = (event: React.ChangeEvent<HTMLInputElement>) => {
  //   const files = event.target.files;
  //   if (!files) return;

  //   const newImages: string[] = [];
  //   const maxImages = 3;
  //   const remainingSlots = maxImages - selectedImages.length;
  //   const filesToProcess = Math.min(files.length, remainingSlots);

  //   for (let i = 0; i < filesToProcess; i++) {
  //     const file = files[i];
  //     if (file?.type?.startsWith("image/")) {
  //       const reader = new FileReader();
  //       reader.onload = (e: ProgressEvent<FileReader>) => {
  //         const result = e.target?.result;
  //         if (result && typeof result === "string") {
  //           setSelectedImages((prev) => {
  //             if (prev.length >= maxImages) return prev;
  //             return [...prev, result];
  //           });
  //         }
  //       };
  //       reader.readAsDataURL(file);
  //     }
  //   }

  //   // Reset input value to allow selecting the same file again
  //   if (event.target) {
  //     event.target.value = "";
  //   }
  // };

  // const handleAddPhotoClick = (index: number) => {
  //   if (fileInputRef.current && selectedImages.length < 3) {
  //     fileInputRef.current.click();
  //   }
  // };

  // const removeImage = (index: number) => {
  //   setSelectedImages((prev) => prev.filter((_, i) => i !== index));
  // };

  const handleSubmitRating = () => {
    if (isSubmittingRef.current || isPending) return;

    (document.activeElement as HTMLElement | null)?.blur();

    if (comment.length > 200) {
      toast.error("Comment cannot exceed 200 characters");
      return;
    }

    if (!submitRatingResponse?.orderRating) return;

    const starQuestions = submitRatingResponse.orderRating.filter(
      (q) => q.rateMode === "STAR",
    );

    const unratedStarQuestions = starQuestions.filter(
      (q) => !((ratings[q.id] || 0) > 0),
    );

    if (unratedStarQuestions.length > 0) {
      toast.error("Please give at least one star for each rating question");
      return;
    }

    const answers = submitRatingResponse?.orderRating.map((q) => ({
      orderRateId: q.id,
      rateStar: q.rateMode === "STAR" ? ratings[q.id] || 0 : 0,
      rateComment: q.rateMode === "TEXT" ? comments[q.id] || "" : "",
    }));

    isSubmittingRef.current = true;

    // Submit the rating
    submitRating({
      orderId: order?.id ?? orderId ?? "",
      orderSessionId: order?.sessionID ?? sessionId ?? "",
      storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      answers: answers,
    });
  };

  if (isSubmitRatingLoading) {
    return (
      <div className="flex flex-col mx-auto w-full min-h-screen max-w-md items-center justify-center">
        <LoadingAnimation />
      </div>
    );
  }

  return (
    <div className="flex flex-col mx-auto w-full min-h-screen max-w-md overflow-hidden">
      {/* Header */}
      <div className="sticky top-0 z-10 bg-tertiary px-4 py-4 flex items-center justify-center">
        <button
          onClick={() => router.push("/orders")}
          className="absolute left-4"
        >
          <ChevronLeft className="h-6 w-6 text-primary" />
        </button>

        <h1 className="title1">{translate("RateYourOrder")}</h1>
      </div>

      {isSubmitRatingLoading && <LoadingAnimation />}
      {/* Restaurant Info */}
      <div
        className="px-6"
        onPointerDownCapture={(event) => {
          const target = event.target as HTMLElement;
          if (target.closest("button")) {
            (document.activeElement as HTMLElement | null)?.blur();
          }
        }}
      >
        {order?.ratedOrders && order?.ratedOrders?.length > 0 ? (
          /* ===== READ-ONLY VIEW: rateOrder already exists in sessionStorage ===== */
          <>
            <p className="header-font-medium py-2 text-center">
              Review your order rate
            </p>

            {order?.ratedOrders
              .filter(
                (q) =>
                  q.rateStar != null || (q.rateComment && q.rateComment !== ""),
              )
              .map((q) => (
                <div
                  key={q.orderRateId}
                  className={cn(
                    "flex flex-col gap-4 rounded-xl px-2 py-2 mb-4",
                    q.rateMode === "STAR" ? "bg-neutral-50" : "",
                  )}
                >
                  {/* Title */}
                  <p className="title">{q.question}</p>

                  {/* STAR MODE — view only */}
                  {q.rateMode === "STAR" && (
                    <div className="flex space-x-2 mx-auto">
                      {[1, 2, 3, 4, 5].map((star) => (
                        <Star
                          key={star}
                          className={cn("w-8 h-8", {
                            "fill-amber-400 text-amber-400":
                              star <= (q.rateStar || 0),
                            "text-gray-400 fill-gray-400":
                              star > (q.rateStar || 0),
                          })}
                        />
                      ))}
                    </div>
                  )}

                  {/* TEXT MODE — view only */}
                  {q.rateMode === "TEXT" && q.rateComment && (
                    <textarea
                      value={q.rateComment}
                      disabled
                      readOnly
                      className="textarea disabled:opacity-70 disabled:cursor-not-allowed"
                      rows={3}
                    />
                  )}
                </div>
              ))}
          </>
        ) : (
          <>
            <p className="header-font-medium py-2 text-center">
              {translate("EnjoyFreeCookie")}
            </p>
            <p className="subtitle py-2 text-center">
              {translate("CompleteQuickSurvey")}
            </p>

            {submitRatingResponse?.orderRating.map((q) => (
              <div
                key={q.id}
                className={cn(
                  "flex flex-col gap-4 rounded-xl px-2 py-2 mb-4",
                  q.rateMode === "STAR" ? "bg-neutral-50" : "",
                )}
              >
                {/* Title */}
                <p className="title">{q.title}</p>

                {/* STAR MODE */}
                {q.rateMode === "STAR" && (
                  <div className="flex space-x-2 mx-auto">
                    {[1, 2, 3, 4, 5].map((star) => (
                      <Star
                        key={star}
                        className={cn("w-8 h-8 cursor-pointer", {
                          "fill-amber-400 text-amber-400":
                            star <= (ratings[q.id] || 0),
                          "text-gray-400 fill-gray-400":
                            star > (ratings[q.id] || 0),
                        })}
                        onClick={() =>
                          setRatings((prev) => ({
                            ...prev,
                            [q.id]: star,
                          }))
                        }
                      />
                    ))}
                  </div>
                )}

                {/* TEXT MODE */}
                {q.rateMode === "TEXT" && (
                  <>
                    <textarea
                      value={comments[q.id] || ""}
                      onChange={(e) =>
                        setComments((prev) => ({
                          ...prev,
                          [q.id]: e.target.value,
                        }))
                      }
                      className="textarea"
                      placeholder="Optional"
                      maxLength={200}
                    />

                    <div className="text-right textarea-count mr-2">
                      {(comments[q.id] || "").length}/200
                    </div>
                  </>
                )}
              </div>
            ))}
            {/* Save Button */}
            <div className="py-2">
              <Button
                variant={"default"}
                defaultValue={"default"}
                size={"normal"}
                onClick={handleSubmitRating}
                disabled={isPending}
              >
                {isPending
                  ? translate("SubmitingReview")
                  : translate("SubmitReview")}
              </Button>
            </div>
          </>
        )}
      </div>
    </div>
  );
};

export default ReviewPage;
