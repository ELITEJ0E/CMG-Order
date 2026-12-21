"use client";
import React, { useState, useMemo, useEffect, useRef } from "react";
import OrderItem from "./OrderItem";
import { Sheet, SheetContent, SheetTrigger } from "@/components/ui/sheet";
import { api } from "@/trpc/react";
import { cn } from "@/lib/utils";
import Cookies from "js-cookie";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import LoadingAnimation from "@/components/loadingAnimation";

interface OrderListProps {
  activeTab: string;
}

interface Order {
  id: string;
  date: string;
  time: string;
  status: string;
  sessionID: string;
  type: string;
}

export interface ISVGProps extends React.SVGProps<SVGSVGElement> {
  size?: number;
  className?: string;
}

export const LoadingSpinner = ({
  size = 24,
  className,
  ...props
}: ISVGProps) => {
  return (
    <svg
      xmlns="http://www.w3.org/2000/svg"
      width={size}
      height={size}
      {...props}
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="2"
      strokeLinecap="round"
      strokeLinejoin="round"
      className={cn("animate-spin", className)}
    >
      <path d="M21 12a9 9 0 1 1-6.219-8.56" />
    </svg>
  );
};

const OrderLoader = () => {
  return (
    <div className="animate-pulse">
      <article className="cardBorder flex overflow-hidden rounded-xl mb-5 justify-center items-center p-6">
        <div className="flex flex-col w-full max-w-md space-y-4">
          <div className="flex justify-between">
            <div className="h-6 bg-gray-200 rounded w-32"></div>
            <div className="h-6 bg-gray-200 rounded w-20"></div>
          </div>
          <div className="h-4 bg-gray-200 rounded w-40"></div>
          <div className="border-t border-gray-200 pt-4"></div>
          <div className="h-5 bg-gray-200 rounded w-48"></div>
          <div className="flex justify-between">
            <div className="h-4 bg-gray-200 rounded w-16"></div>
            <div className="h-4 bg-gray-200 rounded w-20"></div>
          </div>
          <div className="h-4 bg-gray-200 rounded w-24 ml-auto"></div>
          <div className="flex gap-2.5 mt-3.5">
            <div className="h-12 bg-gray-200 rounded-full w-full"></div>
            <div className="h-12 bg-gray-200 rounded-full w-full"></div>
          </div>
        </div>
        <LoadingAnimation />
      </article>
    </div>
  );
};

const AccountLoadingSkeleton = () => {
  return (
    <div className="flex flex-col items-center justify-center h-32">
      <div className="relative">
        <div className="w-16 h-16 bg-gray-200 rounded-full flex items-center justify-center">
          <div className="w-8 h-8 bg-gray-300 rounded-full"></div>
        </div>
      </div>
    </div>
  );
};

const OrderList: React.FC<OrderListProps> = ({ activeTab }) => {
  const { translate } = useTranslation();
  const [selectedFilter, setSelectedFilter] = useState<string | null>(null);
  const [allOrders, setAllOrders] = useState<Order[]>([]);
  const [page, setPage] = useState(1);
  const [hasMore, setHasMore] = useState(true);
  const [isInitialLoad, setIsInitialLoad] = useState(true);
  const [account, setAccount] = useState<string | undefined>(undefined);
  const [shouldLoadMore, setShouldLoadMore] = useState(false);

  const loadingRef = useRef<HTMLDivElement>(null);
  const observerRef = useRef<IntersectionObserver | null>(null);
  const containerRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const accountId = Cookies.get("accountId");
    setAccount(accountId);
  }, []);

  const orderType = activeTab === "Delivery" ? "DELIVERY" : "PICKUP";

  const {
    data: orderList,
    isLoading: isOrderListLoading,
    isFetching,
  } = api.post.getOrderList.useQuery(
    {
      accountID: account ?? "",
      orderType: orderType,
      orderStatus: "",
      page: page,
      pageSize: 10,
    },
    {
      enabled: !!account,
      staleTime: 5 * 1000,
    },
  );

  useEffect(() => {
    setAllOrders([]);
    setPage(1);
    setHasMore(true);
    setIsInitialLoad(true);
    setSelectedFilter(null);
    setShouldLoadMore(false);
  }, [activeTab]);

  useEffect(() => {
    if (!orderList?.orderList) return;

    if (page === 1) {
      setAllOrders(orderList.orderList as Order[]);
      setIsInitialLoad(false);
    } else {
      setAllOrders((prev) => {
        const existingSessionIds = new Set(
          prev.map((order) => order.sessionID),
        );
        const newOrders = orderList.orderList.filter(
          (order: Order) => !existingSessionIds.has(order.sessionID),
        ) as Order[];

        return [...prev, ...newOrders];
      });
    }

    if (orderList.orderList.length < 10) {
      setHasMore(false);
    } else {
      setHasMore(true);
    }

    setShouldLoadMore(false);
  }, [orderList, page]);

  useEffect(() => {
    if (shouldLoadMore && !isFetching && hasMore) {
      setPage((prev) => prev + 1);
      setShouldLoadMore(false);
    }
  }, [shouldLoadMore, isFetching, hasMore, page]);

  useEffect(() => {
    if (!hasMore || isFetching) {
      return;
    }

    if (observerRef.current) {
      observerRef.current.disconnect();
      observerRef.current = null;
    }

    const observer = new IntersectionObserver(
      (entries) => {
        const target = entries[0];
        if (target.isIntersecting && !isFetching && hasMore) {
          setShouldLoadMore(true);
        }
      },
      {
        root: null,
        rootMargin: "100px",
        threshold: 0.1,
      },
    );

    observerRef.current = observer;

    const timeoutId = setTimeout(() => {
      if (loadingRef.current) {
        observer.observe(loadingRef.current);
      }
    }, 100);

    return () => {
      clearTimeout(timeoutId);
      if (observerRef.current) {
        observerRef.current.disconnect();
        observerRef.current = null;
      }
    };
  }, [hasMore, isFetching]);

  const handleScroll = useMemo(() => {
    return () => {
      if (!containerRef.current || !hasMore || isFetching) return;

      const container = containerRef.current;
      const scrollTop = container.scrollTop;
      const scrollHeight = container.scrollHeight;
      const clientHeight = container.clientHeight;

      if (scrollHeight - scrollTop - clientHeight < 200) {
        setShouldLoadMore(true);
      }
    };
  }, [hasMore, isFetching]);

  useEffect(() => {
    const container = containerRef.current;
    if (container) {
      container.addEventListener("scroll", handleScroll);
      return () => container.removeEventListener("scroll", handleScroll);
    }
  }, [handleScroll]);

  const handleFilterClick = (filter: string) => {
    setSelectedFilter((prev) => (prev === filter ? null : filter));
  };

  const filteredOrders = useMemo(() => {
    const orders =
      selectedFilter === null
        ? allOrders
        : allOrders.filter((order) => order.status === selectedFilter);

    return orders.sort((a, b) => {
      const datetimeA = `${a.date}T${a.time}`;
      const datetimeB = `${b.date}T${b.time}`;
      return datetimeB.localeCompare(datetimeA);
    });
  }, [allOrders, selectedFilter]);

  const isEmpty = filteredOrders.length === 0;

  if (!account) {
    return (
      <section className="flex flex-col justify-center p-6 w-full bg-white min-h-screen">
        <AccountLoadingSkeleton />
      </section>
    );
  }

  if (isInitialLoad && isOrderListLoading) {
    return (
      <section className="flex flex-col justify-center p-6 w-full bg-white min-h-screen">
        <div className="space-y-4 mt-6">
          {[1, 2, 3].map((i) => (
            <OrderLoader key={i} />
          ))}
        </div>
      </section>
    );
  }

  return (
    <section className="flex flex-col justify-center p-6 w-full bg-white">
      <div className="rounded-3xl"></div>
      <Sheet>
        <div className="flex justify-end">
          <SheetTrigger asChild>
            <div className="px-1">
              <img
                src="/images/filter_icon.svg"
                className="w-[24px] h-[24px] float-right cursor-pointer mb-2"
                alt="Filter"
              />
            </div>
          </SheetTrigger>
        </div>
        <SheetContent
          side="bottom"
          className="p-0 mx-auto max-w-md rounded-t-3xl overflow-hidden"
        >
          <div className="flex flex-col p-6 gap-4 bg-white text-primary font-medium border-b border-gray-300 mb-[-25px]">
            <div className="text-lg font-bold mx-auto items-center">
              {translate("Filter")}
            </div>
            <div className="border-b border-gray-300" />
            <div
              className="flex items-center cursor-pointer"
              onClick={() => handleFilterClick("InProgress")}
            >
              {translate("InProgress")}
              {selectedFilter === "InProgress" && (
                <img
                  src="/images/OrderClick.png"
                  className="w-4 h-4 ml-auto"
                  alt="Selected"
                />
              )}
            </div>
            <div className="border-b border-gray-300" />
            <div
              className="flex items-center cursor-pointer"
              onClick={() => handleFilterClick("ToPay")}
            >
              {translate("ToPay")}
              {selectedFilter === "ToPay" && (
                <img
                  src="/images/OrderClick.png"
                  className="w-4 h-4 ml-auto"
                  alt="Selected"
                />
              )}
            </div>
            <div className="border-b border-gray-300" />
            <div
              className="flex items-center cursor-pointer"
              onClick={() => handleFilterClick("Completed")}
            >
              {translate("Completed")}
              {selectedFilter === "Completed" && (
                <img
                  src="/images/OrderClick.png"
                  className="w-4 h-4 ml-auto"
                  alt="Selected"
                />
              )}
            </div>
            <div className="border-b border-gray-300" />
            <div
              className="flex items-center cursor-pointer"
              onClick={() => handleFilterClick("Cancelled")}
            >
              {translate("CancelledRefund")}
              {selectedFilter === "Cancelled" && (
                <img
                  src="/images/OrderClick.png"
                  className="w-4 h-4 ml-auto"
                  alt="Selected"
                />
              )}
            </div>
          </div>
        </SheetContent>
      </Sheet>

      <div
        ref={containerRef}
        className="flex flex-col w-full max-w-[780px] min-h-screen overflow-auto"
      >
        {isOrderListLoading && page === 1 ? (
          <div className="space-y-4">
            {[1, 2, 3].map((i) => (
              <OrderLoader key={i} />
            ))}
          </div>
        ) : isEmpty && !isFetching ? (
          <div className="flex flex-col items-center justify-center h-32 space-y-4">
            <div className="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center">
              <svg
                className="w-8 h-8 text-gray-400"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  strokeWidth={1.5}
                  d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"
                />
              </svg>
            </div>
            <p className="text-gray-700 font-medium">
              {translate("NoOrdersYet")}
            </p>
          </div>
        ) : (
          <>
            {filteredOrders.map((order) => (
              <OrderItem key={order.sessionID} {...order} />
            ))}

            <div
              ref={loadingRef}
              className="h-24 flex flex-col justify-center items-center w-full"
            >
              {isFetching && hasMore && (
                <div className="w-full max-w-md animate-pulse">
                  <div className="bg-white rounded-xl border border-gray-200 p-4">
                    <div className="flex items-center space-x-3">
                      <div className="w-10 h-10 bg-gray-200 rounded-full"></div>
                      <div className="flex-1 space-y-2">
                        <div className="h-3 bg-gray-200 rounded w-3/4"></div>
                        <div className="h-2 bg-gray-200 rounded w-1/2"></div>
                      </div>
                    </div>
                  </div>
                </div>
              )}

              {!hasMore && filteredOrders.length > 0 && (
                <div className="flex flex-col items-center space-y-3">
                  <div className="w-12 h-12 bg-gray-100 rounded-full flex items-center justify-center">
                    <svg
                      className="w-6 h-6 text-gray-400"
                      fill="none"
                      stroke="currentColor"
                      viewBox="0 0 24 24"
                    >
                      <path
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        strokeWidth={2}
                        d="M5 13l4 4L19 7"
                      />
                    </svg>
                  </div>
                  <p className="text-sm text-gray-500">
                    {translate("NoMoreOrders")}
                  </p>
                </div>
              )}
            </div>
          </>
        )}
      </div>
    </section>
  );
};

export default OrderList;
