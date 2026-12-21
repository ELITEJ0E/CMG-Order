"use client";
import React, { use, useState } from "react";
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

const ReviewPage = () => {
  const [rating, setRating] = useState(1);
  const [satisfaction, setSatisfaction] = useState(1);
  const [comment, setComment] = useState("");
  const [selectedCategories, setSelectedCategories] = useState<string[]>([]);
  const [selectedImages, setSelectedImages] = useState<string[]>([]);
  const fileInputRef = React.useRef<HTMLInputElement>(null);
  const router = useRouter();
  const { storeId } = useAppContext();
  const { translate } = useTranslation();

  const theme = useTheme();

  const searchParams = useSearchParams();
  const sessionId = searchParams.get("orderID");

  const { mutate: submitRating, isPending } = api.post.submitRating.useMutation(
    {
      onSuccess: () => {
        toast.success(translate("RatingSubmitted"));
        // Navigate to the success page
        router.push("/history/rate/submit_rate");
      },
      onError: () => {
        toast.error(translate("RatingSubmissionFailed"));
      },
    },
  );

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
    // Validate required fields
    // if (!sessionId) {
    //   toast.error("Please sign in to submit a review");
    //   return;
    // }

    if (comment.length > 200) {
      toast.error("Comment cannot exceed 200 characters");
      return;
    }

    router.push("/history/rate/submit_rate");

    // Map selected categories to boolean flags
    // const categoryFlags = {
    //   voteTaste: selectedCategories.includes("Taste"),
    //   voteEnvironment: selectedCategories.includes("Environment"),
    //   votePrice: selectedCategories.includes("Price"),
    //   voteService: selectedCategories.includes("Service"),
    // };

    // console.log(
    //   "rating here,",
    //   sessionId,
    //   " ",
    //   storeId,
    //   " ",
    //   rating,
    //   " ",
    //   categoryFlags,
    //   " ",
    //   comment,
    // );

    // // Submit the rating
    // submitRating({
    //   sessionId: sessionId ?? "",
    //   storeId: storeId ?? "",
    //   rating: rating,
    //   ...categoryFlags,
    //   userComment: comment,
    //   createdAt: new Date().toISOString(),
    // });
  };

  return (
    <div className="flex flex-col mx-auto w-full min-h-screen bg-primary rounded-2xl max-w-md overflow-hidden">
      {/* Header */}
      <div className="sticky top-0 z-50 bg-secondary-foreground text-secondary p-4 flex items-center min-h-16 justify-between">
        <Button
          variant={"white"}
          className="w-8 h-8 p-0"
          onClick={() => router.push("/history")}
        >
          {/* <ChevronLeft className="text-secondary " /> */}
          <img src="/images/LeftIcon.svg" alt="left" className="" />
        </Button>

        <h1 className="text-xl mr-8 flex mx-auto justify-center w-full text-center font-semibold text-primary-foreground">
          {translate("RateYourOrder")}
        </h1>
      </div>

      {/* Restaurant Info */}
      <div className="px-8">
        <div className="flex items-center mb-6 flex-col space-y-2 py-2">
          <p className="text-primary-foreground text-2xl font-medium">
            {translate("EnjoyFreeCookie")}
          </p>
          <p className="text-primary-foreground text-center">
            {translate("CompleteQuickSurvey")}
          </p>
        </div>

        <div className="flex flex-col gap-4 bg-neutral-50 rounded-xl mb-5 px-4 py-1">
          <p className="text-base text-center text-primary-foreground font-bold">
            {translate("HowEasyWasNewOrderingSystem")}
          </p>
          <div className="flex space-x-2 mx-auto ">
            {[1, 2, 3, 4, 5].map((star) => (
              <Star
                key={star}
                className={cn("w-8 h-8 cursor-pointer", {
                  "fill-amber-400 text-amber-400": star <= rating,
                  "text-gray-400 fill-gray-400": star > rating,
                })}
                onClick={() => setRating(star)}
              />
            ))}
          </div>
        </div>

        <div className="flex flex-col gap-4 bg-neutral-50 rounded-xl mb-6 px-4 py-1">
          <p className="text-base text-center text-primary-foreground font-bold">
            {translate("WasOrderPreapredExactlyRequested")}
          </p>
          <div className="flex space-x-2 mx-auto ">
            {[1, 2, 3, 4, 5].map((star) => (
              <Star
                key={star}
                className={cn("w-8 h-8 cursor-pointer", {
                  "fill-amber-400 text-amber-400": star <= rating,
                  "text-gray-400 fill-gray-400": star > rating,
                })}
                onClick={() => setSatisfaction(star)}
              />
            ))}
          </div>
        </div>

        {/* Comment Section */}
        <div className="mb-6">
          <p className="text-base text-primary-foreground font-font mb-2">
            {translate("AnythingElseWeShouldKnow")}
          </p>
          <textarea
            value={comment}
            onChange={(e) => setComment(e.target.value)}
            className="w-full h-24 border border-neutral-50 bg-gray-100 rounded-lg p-3 text-sm focus:outline-none focus:border-secondary-foreground text-primary-foreground"
            placeholder={translate("Optional")}
          />
          <div className="text-right text-sm text-gray-300 mr-2">
            {comment.length}/200
          </div>
        </div>
        {/* Save Button */}
        <div className="flex items-end justify-center px-4 py-2">
          <Button
            variant={"default"}
            className="h-14 w-full text-lg rounded-full font-semibold transition-colors"
            onClick={handleSubmitRating}
          >
            {isPending
              ? translate("SubmitingReview")
              : translate("SubmitReview")}
          </Button>
        </div>
      </div>
    </div>
  );
};

export default ReviewPage;
