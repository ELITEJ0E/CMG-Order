import React from "react";
import styles from "@/app/styles/Order.module.css";
import { useTranslation } from "../context/LanguageContext/useTranslation";

const OrderHeader: React.FC = () => {
  const { translate } = useTranslation();
  return (
    <header className="text-primary flex flex-col w-full text-xl font-semibold text-center whitespace-nowrap shadow-xl">
      <h1 className="bg-secondary px-16 py-5 w-full font-secondary font-bold">{translate("History")}</h1>
    </header>
  );
};

export default OrderHeader;
