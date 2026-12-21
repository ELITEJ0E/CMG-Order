import React, { useEffect, useState } from "react";
import {
  Sheet,
  SheetContent,
  SheetTitle,
  SheetTrigger,
} from "@/components/ui/sheet";

import { Button } from "@/components/ui/button";
import { InputPhone } from "@/components/ui/input-phone";

import { X, Search, ChevronLeft } from "lucide-react";
import { useRouter } from "next/navigation";

import { Label } from "@/components/ui/label";

import {
  Autocomplete,
  GoogleMap,
  Marker,
  useLoadScript,
} from "@react-google-maps/api";

interface NewAddressSheetProps {
  children: React.ReactNode;
}

interface Place {
  formatted_address?: string;
  geometry?: {
    location: {
      lat: () => number;
      lng: () => number;
    };
  };
}

interface Coordinates {
  lat: number;
  lng: number;
}

interface FormData {
  addressTitle: string;
  unitNumber: string;
  fullName: string;
  isDefault: boolean;
}

export const NewAddressSheet: React.FC<NewAddressSheetProps> = ({
  children,
}) => {
  const router = useRouter();
  const [currentLocation, setCurrentLocation] = useState<Coordinates | null>(
    null,
  );
  const [selectedLocation, setSelectedLocation] = useState<Coordinates | null>(
    null,
  );
  const [formData, setFormData] = useState<FormData>({
    addressTitle: "",
    unitNumber: "",
    fullName: "",
    isDefault: false,
  });
  const [phoneNumber, setPhoneNumber] = useState("");
  const [selectedAddress, setSelectedAddress] = useState("");
  const [isLoading, setIsLoading] = useState(true);

  const { isLoaded, loadError } = useLoadScript({
    googleMapsApiKey: process.env.NEXT_PUBLIC_GOOGLE_MAP_API!,
    libraries: ["places"],
  });

  const getCurrentLocation = () => {
    if (navigator.geolocation) {
      navigator.geolocation.getCurrentPosition(
        (position) => {
          const coords = {
            lat: position.coords.latitude,
            lng: position.coords.longitude,
          };
          setCurrentLocation(coords);
          setSelectedLocation(coords);
          const geocoder = new google.maps.Geocoder();
          geocoder.geocode({ location: coords }, (results, status) => {
            if (status === google.maps.GeocoderStatus.OK && results?.[0]) {
              setSelectedAddress(results[0].formatted_address);
            }
          });
          setIsLoading(false);
        },
        (error) => {
          console.error("Error getting location:", error);
          setIsLoading(false);
        },
      );
    }
  };

  useEffect(() => {
    if (isLoaded && !loadError) {
      getCurrentLocation();
    }
  }, [isLoaded, loadError]);

  const handleInputChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const { name, value, type, checked } = e.target;
    setFormData((prev) => ({
      ...prev,
      [name]: type === "checkbox" ? checked : value,
    }));
  };

  const handlePlaceSelected = (place: Place) => {
    if (place.geometry?.location) {
      const newLocation = {
        lat: place.geometry.location.lat(),
        lng: place.geometry.location.lng(),
      };
      setSelectedLocation(newLocation);
      setSelectedAddress(place.formatted_address || "");
    }
  };

  const handleMarkerDragEnd = (e: google.maps.MapMouseEvent) => {
    if (e.latLng) {
      const newLocation = {
        lat: e.latLng.lat(),
        lng: e.latLng.lng(),
      };
      setSelectedLocation(newLocation);

      const geocoder = new google.maps.Geocoder();
      geocoder.geocode({ location: newLocation }, (results, status) => {
        if (status === google.maps.GeocoderStatus.OK && results?.[0]) {
          setSelectedAddress(results[0].formatted_address);
        }
      });
    }
  };

  if (loadError) return <div>Error loading maps</div>;
  if (!isLoaded || isLoading) return <div>Loading...</div>;

  const mapOptions = {
    mapTypeControl: false,
    mapTypeControlOptions: {
      position: google.maps.ControlPosition.TOP_LEFT,
    },
    zoomControl: true,
    zoomControlOptions: {
      position: google.maps.ControlPosition.RIGHT_BOTTOM,
    },
    streetViewControl: false,
    fullScreenControl: false,
  };

  return (
    <Sheet>
      <SheetTrigger asChild>{children}</SheetTrigger>
      <SheetContent
        side="right"
        className="p-0 mx-auto w-full max-w-md overflow-hidden"
      >
        <SheetTitle className="hidden">New Address</SheetTitle>
        <div
          className="h-full overflow-y-auto "
          style={{ scrollbarWidth: "none" }}
        >
          <div className="flex flex-col h-screen max-w-md w-full mx-auto bg-white">
            {/* Fixed Header Section */}
            <div className=" bg-white w-full mx-auto">
              <SheetTrigger asChild>
                <div className="sticky top-0 z-50 bg-primary text-secondary p-4 flex items-center min-h-16 justify-between">
                  <ChevronLeft className="w-6 h-6 cursor-pointer" />
                  <h1 className="text-xl mr-8 flex mx-auto justify-center w-full text-center font-semibold">
                    New Address
                  </h1>
                </div>
              </SheetTrigger>

              <SearchBar
                onPlaceSelected={handlePlaceSelected}
                onResetLocation={getCurrentLocation}
              />
            </div>

            {/* Main Content */}
            <div
              className="flex-1 overflow-y-auto"
              style={{ scrollbarWidth: "none" }}
            >
              {/* Map Container */}
              <div className="h-64 w-full relative">
                {selectedLocation && (
                  <GoogleMap
                    mapContainerStyle={{ width: "100%", height: "100%" }}
                    center={selectedLocation}
                    zoom={17}
                    options={mapOptions}
                  >
                    <Marker
                      position={selectedLocation}
                      draggable={true}
                      onDragEnd={handleMarkerDragEnd}
                    />
                  </GoogleMap>
                )}
              </div>

              {/* Form Content */}
              <div className="p-4 space-y-4">
                {/* Selected Address Display */}
                <div className="flex flex-col">
                  <label className="text-[#003828] font-bold text-base mb-1">
                    Address
                  </label>
                  <div className="text-[#003828] text-sm">
                    {selectedAddress}
                  </div>
                </div>

                {/* Form Fields */}
                <div className="space-y-4">
                  {/* Address Title */}
                  <div className="flex flex-col">
                    <label className="text-[#003828] font-bold text-base mb-1">
                      Address Title
                    </label>
                    <input
                      type="text"
                      name="addressTitle"
                      value={formData.addressTitle}
                      onChange={handleInputChange}
                      className="w-full p-3 border border-gray-200 rounded-lg focus:outline-none focus:border-[#C69749] text-[#003828] bg-gray-100"
                      placeholder="Block / Unit No. / Landmarks"
                      required
                    />
                  </div>

                  {/* Unit/House Number */}
                  <div className="flex flex-col">
                    <label className="text-[#003828] font-bold text-base mb-1">
                      Unit / House no.
                    </label>
                    <input
                      type="text"
                      name="unitNumber"
                      value={formData.unitNumber}
                      onChange={handleInputChange}
                      className="w-full p-3 border border-gray-200 rounded-lg focus:outline-none focus:border-[#C69749] text-[#003828] bg-gray-100"
                      placeholder="Block / Unit No. / Landmarks"
                      required
                    />
                  </div>

                  {/* Full Name */}
                  <div className="flex flex-col">
                    <label className="text-[#003828] font-bold text-base mb-1">
                      Full Name
                    </label>
                    <input
                      type="text"
                      name="fullName"
                      value={formData.fullName}
                      onChange={handleInputChange}
                      className="w-full p-3 border border-gray-200 rounded-lg focus:outline-none focus:border-[#C69749] text-[#003828] bg-gray-100"
                      placeholder="Name"
                      required
                    />
                  </div>

                  {/* Contact Number */}
                  <div className="flex flex-col">
                    <Label
                      className="text-[#003828] font-bold text-base mb-1"
                      htmlFor="phone"
                    >
                      Contact Number
                    </Label>
                    <InputPhone
                      value={phoneNumber}
                      onChange={setPhoneNumber}
                      placeholder="Your phone number"
                      defaultCountry="MY"
                      className="bg-transparent mt-2 gap-2"
                    />
                  </div>

                  {/* Default Address Toggle */}
                  <div className="flex items-center justify-between py-2">
                    <span className="text-[#003828] font-medium text-sm">
                      Set as Default Address
                    </span>
                    <label className="relative inline-flex items-center cursor-pointer">
                      <input
                        type="checkbox"
                        name="isDefault"
                        checked={formData.isDefault}
                        onChange={handleInputChange}
                        className="sr-only peer"
                      />
                      <div className="w-11 h-6 bg-gray-200 rounded-full peer peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-green-500"></div>
                    </label>
                  </div>
                </div>

                {/* Save Button */}
                <Button
                  variant={"secondary"}
                  className="w-full p-3 rounded-full"
                  onClick={() => {
                    console.log({
                      address: selectedAddress,
                      location: selectedLocation,
                      ...formData,
                      phoneNumber,
                    });
                  }}
                >
                  Save
                </Button>
              </div>
            </div>
          </div>
        </div>
      </SheetContent>
    </Sheet>
  );
};

const SearchBar = ({
  onPlaceSelected,
  onResetLocation,
}: {
  onPlaceSelected: (place: Place) => void;
  onResetLocation: () => void;
}) => {
  const [searchQuery, setSearchQuery] = useState("");
  const [isEditing, setIsEditing] = useState(false);
  const [autocomplete, setAutocomplete] =
    useState<google.maps.places.Autocomplete | null>(null);
  const inputRef = React.useRef<HTMLInputElement>(null);

  const handleInputClick = () => {
    setIsEditing(true);
    if (inputRef.current) {
      inputRef.current.focus();
      inputRef.current.select();
    }
  };

  const handleBlur = () => {
    setIsEditing(false);
  };

  const onLoad = (autocomplete: google.maps.places.Autocomplete) => {
    setAutocomplete(autocomplete);
    autocomplete.setFields(["formatted_address", "geometry"]);
  };

  const onPlaceChanged = () => {
    if (autocomplete !== null) {
      const place = autocomplete.getPlace();
      setSearchQuery(place.formatted_address || "");
      onPlaceSelected(place as Place);
      setIsEditing(false);
    }
  };

  return (
    <div className="flex sm:flex-row items-center gap-4 p-4 bg-white">
      <div className="relative flex-grow w-full sm:w-auto">
        <div className="relative flex items-center h-12 border border-gray-300 rounded-2xl">
          <Search className="absolute left-3 text-gray-400 z-10" size={20} />
          <Autocomplete
            onLoad={onLoad}
            onPlaceChanged={onPlaceChanged}
            options={{ fields: ["formatted_address", "geometry"] }}
            className="w-full"
          >
            <input
              ref={inputRef}
              type="text"
              placeholder="Search for location"
              className={`w-full h-full pl-10 pr-4 rounded-full focus:outline-none text-gray-600 text-base leading-normal ${
                !isEditing ? "cursor-pointer" : ""
              }`}
              style={{
                textIndent: "0",
                boxSizing: "border-box",
                paddingInline: "2.5rem 1rem",
              }}
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              onClick={handleInputClick}
              onBlur={handleBlur}
              readOnly={!isEditing}
            />
          </Autocomplete>
        </div>
      </div>
      <Button
        variant="secondary"
        className="flex-shrink-0 w-12 h-12 rounded-lg flex items-center justify-center transition-colors p-0"
        onClick={onResetLocation}
      >
        <img
          src="/images/OutletLocation.svg"
          alt="Reset to Current Location"
          width={30}
          height={30}
        />
      </Button>
    </div>
  );
};
