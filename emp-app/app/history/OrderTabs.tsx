"use client";

import React from "react";
import { useTranslation } from "../context/LanguageContext/useTranslation";

interface OrderTabsProps {
  activeTab: string;
  setActiveTab: (tab: string) => void;
}

const OrderTabs: React.FC<OrderTabsProps> = ({ activeTab, setActiveTab }) => {
  const { translate } = useTranslation();

  return (
    <nav className="text-primary flex justify-around items-center text-lg font-bold bg-amber-100/60 h-14">
      {/* Delivery Tab */}
      {/* <div className="relative flex flex-col items-center px-6 w-[150px] font-bold font-secondary">
        <label
          onClick={() => setActiveTab("Delivery")}
          className="cursor-pointer select-none"
        >
          {translate("Delivery")}
        </label>

        {activeTab === "Delivery" && (
          <div className="absolute top-9 bg-quaternary-foreground w-16 h-1 rounded-full" />
        )}
      </div> */}

      {/* Pickup Tab */}
      <div className="relative flex flex-col items-center px-6 w-[150px] font-bold font-secondary">
        <label
          onClick={() => setActiveTab("Pickup")}
          className="cursor-pointer select-none"
        >
          {translate("Pickup")}
        </label>

        {activeTab === "Pickup" && (
          <div className="absolute top-9 bg-quaternary-foreground w-16 h-1 rounded-full" />
        )}
      </div>
    </nav>
  );
};

export default OrderTabs;
