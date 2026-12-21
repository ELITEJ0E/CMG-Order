"use client";

import React from "react";
import { Input } from "@/components/ui/input";
import { Button } from "@/components/ui/button";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Checkbox } from "@/components/ui/checkbox";
import { useState } from "react";
import { RegistrationModel } from "@/models/registrationModel";
import Image from "next/image";
import { useRouter } from "next/navigation";
import { useTranslation } from "../context/LanguageContext/useTranslation";

const RegistrationPage = () => {
  const [model, setModel] = useState(new RegistrationModel());
  const [customerName, setName] = useState("");
  const router = useRouter();

  const handleInputChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    setModel({ ...model, [e.target.name]: e.target.value });
  };

  const handleSelectChange = (name: string) => (value: string) => {
    setModel({ ...model, [name]: value });
  };

  const handleCheckboxChange = (name: string) => (checked: boolean) => {
    setModel({ ...model, [name]: checked });
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    console.log("Form submitted:", model);

    router.push("/home");

    // Here you would typically send the data to your backend
  };

  const { translate } = useTranslation();
  return (
    <div className=" flex flex-col items-center justify-center p-2 max-w-md mx-auto">
      <div className="flex relative flex-col py-5 w-full aspect-[0.41]">
        {/* <img loading="lazy" src="/images/bg-secondlayer.png" alt="" className="object-cover absolute inset-0 size-full" /> */}
        {/* Background pattern */}
        <div className="flex justify-center">
          {/* Logo */}
          {/* <Image
            src="/images/MK Logo.svg"
            width={150}
            height={150}
            alt="logo"
            className="mb-8 "
          /> */}
        </div>
        Registration Form
        <form onSubmit={handleSubmit} className="w-full max-w-md space-y-4">
          <div>
            <label htmlFor="fullName" className="text-white">
              Full Name
            </label>
            <Input
              id="fullName"
              name="fullName"
              value={customerName}
              onChange={handleInputChange}
              placeholder={translate("WhatShouldWeCallYou")}
              className="bg-white"
            />
          </div>

          <div>
            <label className="text-white">Gender</label>
            <div className="flex space-x-2">
              <Button
                type="button"
                variant="outline"
                className={`flex-1 ${
                  model.gender === "male" ? "bg-secondary" : "bg-white"
                } text-primary`}
                onClick={() => setModel({ ...model, gender: "male" })}
              >
                ♂️ Male
              </Button>
              <Button
                type="button"
                variant="outline"
                className={`flex-1 ${
                  model.gender === "female" ? "bg-secondary" : "bg-white"
                } text-primary`}
                onClick={() => setModel({ ...model, gender: "female" })}
              >
                ♀️ Female
              </Button>
            </div>
          </div>

          <div>
            <label className="text-white">Birth Date</label>
            <div className="flex space-x-2">
              <Select
                onValueChange={handleSelectChange("birthMonth")}
                value={model.birthMonth}
              >
                <SelectTrigger className="bg-white">
                  <SelectValue placeholder="Month" />
                </SelectTrigger>
                <SelectContent>
                  {/* Add month options */}
                  <SelectItem value="01">January</SelectItem>
                  <SelectItem value="02">February</SelectItem>
                  {/* ... other months ... */}
                </SelectContent>
              </Select>
              <Select
                onValueChange={handleSelectChange("birthDay")}
                value={model.birthDay}
              >
                <SelectTrigger className="bg-white">
                  <SelectValue placeholder="Day" />
                </SelectTrigger>
                <SelectContent>
                  {/* Add day options */}
                  {[...Array(31)].map((_, i) => (
                    <SelectItem
                      key={i}
                      value={(i + 1).toString().padStart(2, "0")}
                    >
                      {i + 1}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <Select
                onValueChange={handleSelectChange("birthYear")}
                value={model.birthYear}
              >
                <SelectTrigger className="bg-white">
                  <SelectValue placeholder="Year" />
                </SelectTrigger>
                <SelectContent>
                  {/* Add year options */}
                  {[...Array(100)].map((_, i) => (
                    <SelectItem
                      key={i}
                      value={(new Date().getFullYear() - i).toString()}
                    >
                      {new Date().getFullYear() - i}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
          </div>

          <div>
            <label htmlFor="email" className="text-white">
              Email
            </label>
            <Input
              id="email"
              name="email"
              type="email"
              value={model.email}
              onChange={handleInputChange}
              placeholder="Email"
              className="bg-white"
            />
          </div>

          <div className="flex items-center space-x-2">
            <Checkbox
              id="confirmInfo"
              checked={model.confirmInfo}
              onCheckedChange={handleCheckboxChange("confirmInfo")}
            />
            <label htmlFor="confirmInfo" className="text-white text-sm">
              I confirm the information provided above is correct.
            </label>
          </div>

          <div className="flex items-center space-x-2">
            <Checkbox
              id="receiveOffers"
              checked={model.receiveOffers}
              onCheckedChange={handleCheckboxChange("receiveOffers")}
            />
            <label htmlFor="receiveOffers" className="text-white text-sm">
              I want to receive the latest discounts and offers by email/SMS
              from Madam Kwan&apos;s.
            </label>
          </div>

          <p className="text-white text-xs">
            By continue you agree to our{" "}
            <span className="text-secondary">Terms of Service</span> and{" "}
            <span className="text-secondary">Privacy Policy</span>.
          </p>

          <Button variant={"secondary"} className="w-full">
            Register
          </Button>
        </form>
      </div>
    </div>
  );
};

export default RegistrationPage;
