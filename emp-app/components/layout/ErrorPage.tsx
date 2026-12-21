"use client";
import { Button } from "@/components/ui/button";
import Image from "next/image";
import { useRouter } from "next/navigation";

type ErrorType =
  | "offline"
  | "404"
  | "location"
  | "no-results"
  | "maintenance"
  | "something-went-wrong";

interface ErrorPageProps {
  type?: ErrorType;
  title?: string;
  message?: string;
  buttonLabel?: string;
  onRetry?: () => void;
}

export default function ErrorPage({
  type = "404",
  title,
  message,
  buttonLabel,
  onRetry,
}: ErrorPageProps = {}) {
  const content = {
    offline: {
      image: "/images/ErrorNoInternet.svg",
      title: "Whoops!",
      message:
        "No internet connection found. Check your connection and try again.",
      showRetry: true,
    },
    "404": {
      image: "/images/ErrorPageNotFound.svg",
      title: "Opps!",
      message: "Page not found!",
      showRetry: true,
    },
    location: {
      image: "/images/ErrorLocationNotFound.svg",
      title: "Whoops!",
      message: "We were unable to identify your current location.",
      showRetry: true,
    },
    "no-results": {
      image: "/images/ErrorNoResult.svg",
      title: "No Result Found",
      message: "We couldn't find what you search for!",
      showRetry: true,
    },
    maintenance: {
      image: "/images/ErrorMaintenance.svg",
      title: "We're Under Maintenance!",
      message:
        "We apologize for any inconveniences. We'll be back shortly with a smoother experience!\n\nThank you for your patience.",
      showRetry: false,
    },
    "something-went-wrong": {
      image: "/images/ErrorSomethingWentWrong.svg",
      title: "Something went wrong",
      message: "We're sorry, something went wrong. Please try again later.",
      showRetry: true,
    },
  };

  const errorContent = content[type];

  const router = useRouter();

  return (
    <div className="h-screen max-w-md mx-auto flex items-start justify-center p-6 bg-white pt-12">
      <div className="max-w-md w-full flex flex-col items-center text-center px-8">
        <div className="relative w-64 h-64 mb-2">
          <Image
            src={errorContent.image}
            alt=""
            fill
            className="object-contain"
            priority
          />
        </div>
        <div className="space-y-3 mb-8">
          <h1 className="text-3xl font-bold text-primary">
            {title ?? errorContent.title}
          </h1>
          <p className="text-primary">{message ?? errorContent.message}</p>
        </div>
        {errorContent.showRetry && (
          <div className="space-y-5">
            <Button
              variant="secondary"
              onClick={onRetry}
              className="rounded-full w-full py-6 text-lg"
            >
              {buttonLabel ?? "Retry"}
            </Button>

            <Button
              variant="default"
              onClick={() => router.push("/home")}
              className="rounded-full w-full py-6 text-lg"
            >
              {"Back To Home"}
            </Button>
          </div>
        )}
      </div>
    </div>
  );
}
