"use client";

export const NOTIFICATION_PREFERENCE_KEY = "notifications-enabled";

export type LocalNotification = {
  title: string;
  body?: string;
  url?: string;
  tag?: string;
  icon?: string;
};

export type NotificationSupport =
  | "unsupported"
  | "permission-required"
  | "enabled"
  | "denied"
  | "disabled";

function canUseBrowser(): boolean {
  return typeof window !== "undefined" && typeof navigator !== "undefined";
}

export function isNotificationSupported(): boolean {
  return canUseBrowser() && "Notification" in window;
}

export function getNotificationState(): NotificationSupport {
  if (!isNotificationSupported()) return "unsupported";
  if (Notification.permission === "denied") return "denied";
  if (localStorage.getItem(NOTIFICATION_PREFERENCE_KEY) !== "true") {
    return Notification.permission === "default" ? "permission-required" : "disabled";
  }
  return Notification.permission === "granted" ? "enabled" : "permission-required";
}

export async function enableNotifications(): Promise<NotificationSupport> {
  if (!isNotificationSupported()) return "unsupported";
  const permission = await Notification.requestPermission();
  if (permission !== "granted") {
    localStorage.removeItem(NOTIFICATION_PREFERENCE_KEY);
    return permission === "denied" ? "denied" : "permission-required";
  }
  localStorage.setItem(NOTIFICATION_PREFERENCE_KEY, "true");
  return "enabled";
}

export function disableNotifications(): void {
  if (!canUseBrowser()) return;
  localStorage.removeItem(NOTIFICATION_PREFERENCE_KEY);
}

/** Displays an API-result notification while the app/PWA is open. */
export async function notifyFromApiResult(notification: LocalNotification): Promise<boolean> {
  if (getNotificationState() !== "enabled") return false;

  const options: NotificationOptions = {
    body: notification.body,
    icon: notification.icon,
    tag: notification.tag,
    data: { url: notification.url ?? "/" },
  };

  const registration = await navigator.serviceWorker?.ready.catch(() => undefined);
  if (registration?.showNotification) {
    await registration.showNotification(notification.title, options);
    return true;
  }

  new Notification(notification.title, options);
  return true;
}
