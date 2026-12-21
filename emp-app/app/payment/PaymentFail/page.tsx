"use client";

import React, { useState } from "react";
import { useParams, useRouter } from "next/navigation";
import { Button } from "@/components/ui/button";
import PaymentFailed from "./PaymentFail";

export default function Page() {
  return (
    <div>
      <PaymentFailed />
    </div>
  );
}
