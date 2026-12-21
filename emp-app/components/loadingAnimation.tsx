"use client";

import Image from "next/image";

type LoadingAnimationProps = {
  bgColor?: string;
  width?: number | string;
  height?: number | string;
  className?: string;
};

export default function LoadingAnimation({
  bgColor = "",
  width = 140,
  height = 140,
  className = "fixed inset-0 flex items-center justify-center z-50 select-none",
}: LoadingAnimationProps) {
  return (
    <div className={className} style={{ backgroundColor: bgColor }}>
      <Image
        src="/animations/subway-flip-load.gif"
        alt=""
        width={typeof width === "number" ? width : 140}
        height={typeof height === "number" ? height : 140}
        style={{ width, height }}
      />
    </div>
  );
}
