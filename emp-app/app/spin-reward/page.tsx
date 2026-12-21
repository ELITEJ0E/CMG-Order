"use client";

import React, { useState } from "react";
import Image from "next/image";
import { Button } from "@/components/ui/button";
import { useRouter } from "next/navigation";
import { X } from "lucide-react";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { useTheme } from "@/app/context/ThemeContext";
import { api } from "@/trpc/react";
// import { useAppContext } from "../context/AppContext";
import Cookies from "js-cookie";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import { TranslationKey } from "../context/LanguageContext/LanguageLabel";

interface SpinReward {
  spinRewardId: number;
  name: string;
  value: number;
  valueType: string;
  type: string;
  winningProbability: number;
  themeId: number;
}

const INITIAL_OFFSET = -22.5;

export default function SpinReward() {
  const { translate } = useTranslation();
  const [isSpinning, setIsSpinning] = useState(false);
  const [hasSpun, setHasSpun] = useState(false);
  const [spinDegrees, setSpinDegrees] = useState(INITIAL_OFFSET);
  const [showWinDialog, setShowWinDialog] = useState(false);
  const [showNoChanceDialog, setShowNoChanceDialog] = useState(false);
  const [currentPrize, setCurrentPrize] = useState<SpinReward | null>(null);
  const router = useRouter();
  const theme = useTheme();
  const account = Cookies.get("accountId");
  const PRIZES: SpinReward[] = theme?.data?.spinRewards ?? [];

  const getDisplayValue = (prize: SpinReward): string => {
    if (prize.type === "points") {
      return `${prize.value} ${translate(
        Number(prize.value) > 1 ? "Points" : "Point",
      )}`;
    } else if (prize.type === "currency") {
      if (prize.valueType === "percentage") {
        return `${prize.value}% ${translate("OffDiscount")}`;
      }
      return `RM${prize.value}`;
    }
    return prize.name;
  };

  // Change from useQuery to useMutation
  const { mutate: assignRewardMutation } = api.post.assignReward.useMutation({
    onSuccess: (data) => {
      if (!data?.reward || !PRIZES) return;

      const rewardNameFromAPI = data.reward.name;
      const selectedPrizeIndex = PRIZES.findIndex(
        (prize) => getDisplayValue(prize) === rewardNameFromAPI,
      );

      setIsSpinning(true);
      setHasSpun(true);

      const targetDegrees = calculateTargetDegrees(selectedPrizeIndex);
      const fullRotations = (5 + Math.floor(Math.random() * 5)) * 360;
      const newSpinDegrees = fullRotations + targetDegrees + INITIAL_OFFSET;
      setSpinDegrees(newSpinDegrees);

      setTimeout(async () => {
        setIsSpinning(false);
        setCurrentPrize(PRIZES[selectedPrizeIndex]);
        setShowWinDialog(true);

        // Refetch chances after everything is done
        await refetchChances();
      }, 5000);
    },
    onError: (error) => {
      console.error("Error assigning reward:", error);
      setIsSpinning(false);
    },
  });

  // Inside your SpinReward component
  const { data: chancesData, refetch: refetchChances } =
    api.post.getChances.useQuery({
      accountId: account ?? "",
      brandId: "SUBWAY",
    });

  const calculateTargetDegrees = (prizeIndex: number): number => {
    const sectorSize = 360 / PRIZES.length;
    const targetDegree = 360 - (prizeIndex * sectorSize + sectorSize / 2);

    const adjustment = sectorSize / 2;
    return targetDegree + adjustment;
  };

  const handleSpin = () => {
    if (isSpinning || chancesData?.chances === 0) {
      if (chancesData?.chances === 0) {
        setShowNoChanceDialog(true);
      }
      return;
    }

    // Call the mutation when button is clicked
    assignRewardMutation({
      accountId: account ?? "",
      brandId: "SUBWAY",
    });
  };

  return (
    <>
      <div className="primaryFont min-h-screen flex flex-col items-center justify-center w-full bg-white overflow-hidden max-w-md mx-auto">
        <div className="flex flex-col items-center justify-center min-h-screen -mt-6">
          <Button
            variant="link"
            size="sm"
            className="ml-72 my-9 z-50 w-6 h-6 rounded-full bg-gray-300/10 p-0"
            onClick={() => router.back()}
          >
            <X className="w-4 h-4 text-primary" />
          </Button>

          <div className="relative w-full aspect-square mx-auto p-0">
            <Image
              src={theme.data?.wheelBackground ?? "/images/SpinFrame.svg"}
              alt="Wheel Frame"
              width={400}
              height={400}
              className="absolute -mt-7 ml-1 w-full h-full z-10"
            />

            <div className="-mt-14 ml-1 relative w-full h-full flex items-center justify-center z-20">
              <svg
                viewBox="0 0 100 100"
                className="absolute w-[66%] h-[66%]"
                style={{
                  transform: `rotate(${spinDegrees}deg)`,
                  transition: isSpinning
                    ? "transform 5s cubic-bezier(0.32, 0, 0.67, 0.99)"
                    : "transform 0.5s ease-out",
                }}
              >
                {PRIZES.map((prize, index) => {
                  const sectorSize = 360 / PRIZES.length;
                  const startAngle = index * sectorSize;
                  const endAngle = (index + 1) * sectorSize;
                  const isEven = index % 2 === 0;

                  const startX =
                    50 + 50 * Math.cos(((startAngle - 90) * Math.PI) / 180);
                  const startY =
                    50 + 50 * Math.sin(((startAngle - 90) * Math.PI) / 180);
                  const endX =
                    50 + 50 * Math.cos(((endAngle - 90) * Math.PI) / 180);
                  const endY =
                    50 + 50 * Math.sin(((endAngle - 90) * Math.PI) / 180);

                  const textRadius = 35;
                  const textAngle = startAngle + sectorSize / 2;
                  const textX =
                    50 +
                    textRadius * Math.cos(((textAngle - 90) * Math.PI) / 180);
                  const textY =
                    50 +
                    textRadius * Math.sin(((textAngle - 90) * Math.PI) / 180);

                  const pathData = `
                    M 50 50
                    L ${startX} ${startY}
                    A 50 50 0 0 1 ${endX} ${endY}
                    Z
                  `;

                  return (
                    <g key={index}>
                      <path
                        d={pathData}
                        className={isEven ? "fill-primary" : "fill-tertiary"}
                        stroke="currentColor"
                        strokeWidth="0.5"
                      />
                      <text
                        x={textX}
                        y={textY}
                        className={isEven ? "fill-tertiary" : "fill-primary"}
                        fontSize="6"
                        textAnchor="middle"
                        dominantBaseline="middle"
                        transform={`rotate(${textAngle} ${textX} ${textY})`}
                        style={{ fontWeight: "semibold" }}
                      >
                        <tspan x={textX} dy="-2.5">
                          {prize.name.split(" ")[0]}
                        </tspan>
                        <tspan x={textX} dy="5">
                          {translate(
                            prize.name.split(" ")[1] as TranslationKey,
                          ) || ""}
                        </tspan>
                      </text>
                    </g>
                  );
                })}

                <circle cx="50" cy="50" r="15" fill="#FFD700">
                  <text
                    x="50"
                    y="50"
                    textAnchor="middle"
                    dominantBaseline="middle"
                    fontSize="6"
                    className="fill-primary"
                    style={{ fontWeight: "bold" }}
                  >
                    {translate("Spin")}
                  </text>
                </circle>
              </svg>

              <Image
                src="/images/SpinPoint.svg"
                alt="Pointer"
                width={70}
                height={70}
                className="absolute top-1/2 -mt-32 w-10 h-10 object-cover"
              />

              <Button
                variant="link"
                onClick={handleSpin}
                disabled={isSpinning}
                className={`absolute w-24 h-24 p-0 ${
                  chancesData?.chances === 0
                    ? "opacity-50 cursor-not-allowed"
                    : ""
                }`}
              >
                <img
                  src="/images/SpinButton.svg"
                  alt="Spin Button"
                  className="w-full h-full object-cover"
                />
              </Button>
            </div>

            <div className="absolute -top-2 -right-2 text-[#D4B88C] text-2xl z-30">
              ★
            </div>
            <div className="absolute -bottom-2 -left-2 text-[#D4B88C] text-2xl z-30">
              ★
            </div>
          </div>

          <div className="w-72 flex flex-col gap-3.5">
            <h1 className="text-3xl font-semibold text-center text-primary">
              {translate("PrizesAway")}
            </h1>

            <div className="text-center text-base font-normal space-y-1">
              <p className="text-primary">{translate("SpinChance")}</p>
              <div className="border-b border-gray-300 opacity-40 my-8 py-5" />
              <p className="text-primary pt-8 pb-10">
                {chancesData?.chances} {translate("Chance")}
              </p>
            </div>
          </div>
        </div>
      </div>
      <Dialog open={showWinDialog} onOpenChange={setShowWinDialog}>
        <DialogContent className="sm:max-w-xs bg-white rounded-3xl">
          <DialogHeader>
            <DialogTitle className="text-center text-2xl font-semibold text-gray-800">
              {translate("Congratulations")}
            </DialogTitle>
          </DialogHeader>
          <div className="flex flex-col items-center space-y-4">
            <p className="text-gray-600 text-sm">
              {translate("WonPrize")}{" "}
              {currentPrize ? getDisplayValue(currentPrize) : ""}!
            </p>

            <img
              src="/images/Congratulation.svg"
              alt="Congratulations"
              className="w-40 h-40 object-cover"
            />
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={showNoChanceDialog} onOpenChange={setShowNoChanceDialog}>
        <DialogContent className="sm:max-w-xs bg-white rounded-3xl">
          <DialogHeader>
            <DialogTitle className="text-center text-2xl font-semibold text-gray-800">
              {translate("Oops")}
            </DialogTitle>
          </DialogHeader>
          <div className="flex flex-col items-center space-y-4">
            <div className="flex flex-col">
              <p className="text-gray-600 text-sm text-center">
                {translate("NoSpinsLeft")}
              </p>
              <p className="text-gray-600 text-sm w-56 text-center">
                {translate("ComeBackTomorrow")}
              </p>
            </div>
            <img
              src="/images/Congratulation.svg"
              alt="No Chances"
              className="w-40 h-40 object-cover"
            />
          </div>
        </DialogContent>
      </Dialog>
    </>
  );
}
