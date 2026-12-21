import React, { useCallback } from "react";
import { type EmblaOptionsType, type EmblaCarouselType } from "embla-carousel";
import { DotButton, useDotButton } from "./EmblaCarouselDotButton";
import Autoplay from "embla-carousel-autoplay";
import useEmblaCarousel from "embla-carousel-react";
import { cn } from "@/lib/utils";

type SlideType = {
  src: string;
  alt: string;
  title: string;
};

type PropType = {
  slides: SlideType[];
  options?: EmblaOptionsType;
  onSlideClick?: (slide: SlideType) => void;
  imageFit?: "cover" | "contain";
  aspectRatio?: "square" | "video" | "auto";
  showDots?: boolean;
};

export const EmblaCarousel: React.FC<PropType> = (props) => {
  const {
    slides,
    options,
    onSlideClick,
    imageFit = "cover",
    aspectRatio = "square",
    showDots = true,
  } = props;

  const [emblaRef, emblaApi] = useEmblaCarousel(options, [
    Autoplay({
      delay: 4000,
      stopOnInteraction: false,
    }),
  ]);

  const onNavButtonClick = useCallback((emblaApi: EmblaCarouselType) => {
    const autoplay = emblaApi?.plugins()?.autoplay;
    if (!autoplay) return;

    const resetOrStop =
      autoplay.options.stopOnInteraction === false
        ? autoplay.reset
        : autoplay.stop;

    resetOrStop();
  }, []);

  const { selectedIndex, scrollSnaps, onDotButtonClick } = useDotButton(
    emblaApi,
    onNavButtonClick,
  );
  return (
    <div>
      {/* Carousel container */}
      <div
        className={cn(
          "overflow-hidden rounded-3xl shadow-xl",
          aspectRatio === "video" && "aspect-[16/9]",
        )}
        ref={emblaRef}
      >
        <div
          className={cn(
            "flex",
            aspectRatio !== "auto" && "-ml-3",
            aspectRatio === "video" && "h-full",
          )}
        >
          {slides.map((slide, index) => (
            <div
              className={cn(
                "relative flex-[0_0_100%] min-w-0",
                aspectRatio !== "auto" && "pl-3",
                aspectRatio === "video" && "h-full",
                aspectRatio === "auto" && "flex items-center",
              )}
              key={index}
              onClick={() => onSlideClick?.(slide)}
            >
              <div
                className={cn(
                  "relative w-full overflow-hidden",
                  aspectRatio === "square"
                    ? "aspect-square rounded-3xl"
                    : aspectRatio === "video"
                      ? "h-full"
                      : "",
                )}
              >
                <img
                  src={slide.src}
                  alt={slide.alt}
                  className={cn(
                    aspectRatio === "auto"
                      ? "block h-auto w-full"
                      : "h-full w-full",
                    aspectRatio !== "auto" &&
                      (imageFit === "contain" ? "object-contain" : "object-cover"),
                  )}
                  loading="lazy"
                />
              </div>
            </div>
          ))}
        </div>
      </div>

      {/* Dots BELOW the carousel */}
      {showDots && scrollSnaps.length > 1 && (
        <div className="flex justify-center gap-2 mt-3">
          {scrollSnaps.map((_, index) => (
            <DotButton
              key={index}
              onClick={() => onDotButtonClick(index)}
              className={`w-2.5 h-2.5 rounded-full transition-all duration-300 ${
                index === selectedIndex
                  ? "bg-tertiary-foreground scale-110"
                  : "bg-gray-300 hover:bg-gray-400"
              }`}
            />
          ))}
        </div>
      )}
    </div>
  );
};
