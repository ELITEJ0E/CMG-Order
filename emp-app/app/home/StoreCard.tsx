import React from "react";
import Image from "next/image";

interface StoreCardProps {
  name: string;
  address: string;
  hours: string;
  isOpen: boolean;
  image: string;
  phone: string;
  onClick?: () => void;
}

const StoreCard: React.FC<StoreCardProps> = ({
  name,
  address,
  hours,
  isOpen,
  image,
  phone,
  onClick,
}) => {
  const [imageError, setImageError] = React.useState(false);

  return (
    <div
      className="flex flex-col w-full bg-secondary rounded-2xl gap-2 overflow-hidden cursor-pointer"
      onClick={onClick}
    >
      <div className="relative w-full h-40">
        <Image
          src={
            !image || imageError ? "/images/StoreImageNotAvailableH.svg" : image
          }
          alt={name}
          layout="fill"
          objectFit="cover"
          onError={() => setImageError(true)}
          className="rounded-2xl"
        />
      </div>

      <div className="flex flex-col px-1">
        <span className="font-bold text-lg text-primary truncate">{name}</span>
      </div>
    </div>
  );
};

export default StoreCard;
