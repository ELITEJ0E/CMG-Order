"use client";

import { Button } from "@/components/ui/button";
import { useRouter } from "next/navigation";
import { ChevronRight } from "lucide-react";

export default function Page() {
  const router = useRouter();
  const phoneNumber = "60182772388";
  const message = "Hi! I would like to make order! :D"; // Pre-defined message to send

  const handleClick = () => {
    // Encode the message for URL
    const encodedMessage = encodeURIComponent(message);
    // Create WhatsApp URL with both phone number and message
    const whatsappUrl = `https://api.whatsapp.com/send?phone=${phoneNumber}&text=${encodedMessage}`;
    // Open WhatsApp in a new tab
    window.open(whatsappUrl, "_blank");
  };

  return (
    <div
      className="flex flex-col mx-auto w-full max-w-md bg-secondary overflow-y-auto border border-secondary-foreground"
      style={{ scrollbarWidth: "none" }}
    >
      {/* Logo and Brand Section */}
      <div className="flex items-center justify-center">
        <div className="w-36 h-36 mb-5 mt-8">
          {/* <img
            src="/images/MkLogo2.svg"
            alt=""
            className="w-full h-full object-contain"
          /> */}
        </div>
      </div>

      {/* Welcome Text Section */}
      <div className="text-center space-y-3 mb-6 px-4">
        <h1 className="text-primary text-2xl font-extrabold ">
          Welcome to
          <br />
          Madam Kwan’s
          <br />
          Mini Program
        </h1>
        <p className="text-primary text-base">Fast Access, Just a Tap Away</p>
      </div>

      <div className="flex flex-col items-center space-y-4 mb-6">
        <Button
          variant={"default"}
          className="text-sm px-6 py-7 rounded-xl bg-primary text-white font-semibold shadow-md"
          onClick={handleClick}
        >
          Order Now
          <ChevronRight className="w-6 h-6 text-white" />
        </Button>
        <p className="text-primary text-sm tracking-wide">
          Connect • Order • Enjoy
        </p>
      </div>

      {/* Food Image Section */}
      <div className="relative w-full h-full overflow-hidden">
        <img
          src="/images/MenuRojak.jpeg"
          alt=""
          className="w-full h-full object-cover"
        />
      </div>
    </div>
  );
}
