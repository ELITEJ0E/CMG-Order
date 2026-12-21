"use client";

import React, { useEffect, useState } from "react";
import OrderHeader from "./header";
import OrderTabs from "./OrderTabs";
import OrderList from "./OrderList";
import { Footer } from "@/components/ui/Navbar";
import { useSearchParams } from "next/navigation";
import { useTranslation } from "../context/LanguageContext/useTranslation";

const OrderPage: React.FC = () => {
  // const [activeTab, setActiveTab] = useState("Pickup");
  const searchParams = useSearchParams();
  const orderType = searchParams.get("orderType");
  const [activeTab, setActiveTab] = useState<string>("Pickup");
  const { translate } = useTranslation();

  // Set the initial activeTab based on sessionId
  useEffect(() => {
    if (orderType) {
      if (orderType === "PICKUP") {
        setActiveTab("Pickup");
      } else if (orderType === "DELIVERY") {
        setActiveTab("Delivery");
      }
    }
  }, [orderType]); // Only run when sessionId changes

  const handleTabChange = (tab: string) => {
    setActiveTab(tab);
    console.log(`Active tab set to: ${tab}`);
  };

  return (
    <div className="flex flex-col mx-auto w-full bg-white rounded-2xl max-w-md">
      <main className="flex overflow-hidden flex-col mx-auto w-full border border-white border-solid max-w-md mb-24">
        <OrderHeader />
        <OrderTabs activeTab={activeTab} setActiveTab={handleTabChange} />
        <OrderList activeTab={activeTab} />
      </main>
      <div className="fixed bottom-0 w-full max-w-md">
        <Footer activePage={translate("History")} />
      </div>
    </div>
  );
};

export default OrderPage;
