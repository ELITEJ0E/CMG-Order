"use client";

import { toast } from "sonner";
import React, { useContext } from "react";
import { ThemeContext } from "@/app/context/ThemeContext";

type ToastVariant = "success" | "error" | "info" | "warning" | "points";

interface ToastOptions {
  title: string;
  message?: string;
  points?: number | string;
  icon?: string;
  duration?: number;
}

const CustomToast: React.FC<{
  title: string;
  message?: string;
  icon?: string;
  variant: ToastVariant;
}> = ({ title, message, icon, variant }) => {
  const theme = useContext(ThemeContext);
  const iconSrc = icon ?? theme?.data?.pointIcon;

  return (
    <div className="pointer-events-auto rounded-2xl shadow-lg overflow-hidden max-w-[300px] mx-auto bg-gradient-to-br from-tertiary via-tertiary to-tertiary-foreground border border-primary/40">
      <div className="p-4 flex items-center gap-3">
        {iconSrc && (
          <img src={iconSrc} alt="" className="w-6 h-6 text-primary shrink-0" />
        )}
        <div className="flex-1">
          <p className="font-bold text-primary text-sm">{title}</p>
          {message && <p className="text-primary/80 text-xs">{message}</p>}
        </div>
      </div>
    </div>
  );
};

export const Toast = {
  success: (
    title: string,
    message?: string,
    options?: Partial<ToastOptions>,
  ) => {
    toast.custom(
      () => (
        <CustomToast
          title={title}
          message={message}
          icon={options?.icon}
          variant="success"
        />
      ),
      {
        duration: options?.duration ?? 5000,
        position: "top-center",
        style: {
          background: "transparent",
          boxShadow: "none",
          padding: 0,
          margin: "0 auto",
          width: "100%",
          display: "flex",
          justifyContent: "center",
          pointerEvents: "none",
        },
      },
    );
  },

  error: (title: string, message?: string, options?: Partial<ToastOptions>) => {
    toast.custom(
      () => (
        <CustomToast
          title={title}
          message={message}
          icon={options?.icon}
          variant="error"
        />
      ),
      {
        duration: options?.duration ?? 5000,
        position: "top-center",
        style: {
          background: "transparent",
          boxShadow: "none",
          padding: 0,
          margin: "0 auto",
          width: "100%",
          display: "flex",
          justifyContent: "center",
          pointerEvents: "none",
        },
      },
    );
  },

  info: (title: string, message?: string, options?: Partial<ToastOptions>) => {
    toast.custom(
      () => (
        <CustomToast
          title={title}
          message={message}
          icon={options?.icon}
          variant="info"
        />
      ),
      {
        duration: options?.duration ?? 5000,
        position: "top-center",
        style: {
          background: "transparent",
          boxShadow: "none",
          padding: 0,
          margin: "0 auto",
          width: "100%",
          display: "flex",
          justifyContent: "center",
          pointerEvents: "none",
        },
      },
    );
  },

  warning: (
    title: string,
    message?: string,
    options?: Partial<ToastOptions>,
  ) => {
    toast.custom(
      () => (
        <CustomToast
          title={title}
          message={message}
          icon={options?.icon}
          variant="warning"
        />
      ),
      {
        duration: options?.duration ?? 5000,
        position: "top-center",
        style: {
          background: "transparent",
          boxShadow: "none",
          padding: 0,
          margin: "0 auto",
          width: "100%",
          display: "flex",
          justifyContent: "center",
          pointerEvents: "none",
        },
      },
    );
  },

  points: (
    title: string,
    points: number | string,
    message?: string,
    options?: Partial<ToastOptions>,
  ) => {
    toast.custom(
      () => (
        <CustomToast
          title={title}
          message={
            message ??
            `You earned ${points} ${typeof points === "number" && points > 1 ? "points" : "point"}!`
          }
          icon={options?.icon}
          variant="points"
        />
      ),
      {
        duration: options?.duration ?? 5000,
        position: "top-center",
        style: {
          background: "transparent",
          boxShadow: "none",
          padding: 0,
          margin: "0 auto",
          width: "100%",
          display: "flex",
          justifyContent: "center",
          pointerEvents: "none",
        },
      },
    );
  },
};

export const successToast = (title: string, message?: string) => {
  return Toast.success(title, message);
};

export const errorToast = (title: string, message?: string) => {
  return Toast.error(title, message);
};

export const infoToast = (title: string, message?: string) => {
  return Toast.info(title, message);
};

export const warningToast = (title: string, message?: string) => {
  return Toast.warning(title, message);
};

export const pointsToast = (
  title: string,
  points: number | string,
  message?: string,
) => {
  return Toast.points(title, points, message);
};
