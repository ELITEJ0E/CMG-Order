import React from "react";
import { Card, CardContent } from "@/components/ui/card";

export interface Privilege {
  icon: string;
  title: string;
}

export interface MembershipTier {
  name: string;
  image: string;
  privileges: Privilege[];
}
//theme.data?.pointIcon ??
// export const membershipData: MembershipTier[] = [
//   {
//     name: "BRONZE TIER",
//     image: "/images/RewardBronze.svg",
//     privileges: [
//       {
//         icon: "/images/BronzePoint.svg",
//         title: "Tier Welcome Points2222",
//       },
//       {
//         icon: "/images/BronzeCake.svg",
//         title: "2X Birthday Points Rewards",
//       },
//       {
//         icon: "/images/BronzeRM10.svg",
//         title: "RM10 Birthday Treat",
//       },
//       {
//         icon: "/images/BronzeSpeaker.svg",
//         title: "Exclusive Elite Member Promotions",
//       },
//       {
//         icon: "/images/BronzePercentage.svg",
//         title: "Exclusive Elite Member Vouchers",
//       },
//     ],
//   },
//   {
//     name: "SILVER TIER",
//     image: "/images/RewardSilver.svg",
//     privileges: [
//       {
//         icon: "/images/SilverPoint.svg",
//         title: "Tier Welcome Points",
//       },
//       {
//         icon: "/images/SilverCake.svg",
//         title: "3X Birthday Points Rewards",
//       },
//       {
//         icon: "/images/SilverRM20.svg",
//         title: "RM20 Birthday Treat",
//       },
//       {
//         icon: "/images/SilverSpeaker.svg",
//         title: "Exclusive Elite Member Promotions",
//       },
//       {
//         icon: "/images/BronzePercentage.svg",
//         title: "Exclusive Elite Member Vouchers",
//       },
//     ],
//   },
//   {
//     name: "GOLD TIER",
//     image: "/images/RewardGold.svg",
//     privileges: [
//       {
//         icon: "/images/GoldPoint.svg",
//         title: "Tier Welcome Points",
//       },
//       {
//         icon: "/images/GoldCake.svg",
//         title: "4X Birthday Points Rewards",
//       },
//       {
//         icon: "/images/GoldRM50.svg",
//         title: "RM50 Gold Card",
//       },
//       {
//         icon: "/images/GoldSpeaker.svg",
//         title: "Exclusive Elite Member Promotions",
//       },
//       {
//         icon: "/images/BronzePercentage.svg",
//         title: "Exclusive Elite Member Vouchers",
//       },
//       {
//         icon: "/images/GoldBear.svg",
//         title: "Exclusive Event Invitation",
//       },
//     ],
//   },
// ];

interface PrivilegeCardProps {
  icon: string;
  title: string;
}

export const PrivilegeCard: React.FC<PrivilegeCardProps> = ({
  icon,
  title,
}) => (
  <Card className="bg-white border-transparent flex flex-col items-start justify-center">
    <CardContent className="p-2 gap-2 text-center">
      <img
        src={icon}
        alt={title}
        className="w-[100px] h-[100px] mb-2 rounded-3xl"
      />
      <p className="text-black text-base w-[100px] min-h-16 ">{title}</p>
    </CardContent>
  </Card>
);
