import * as React from "react";
import { CaretSortIcon, CheckIcon } from "@radix-ui/react-icons";
import * as RPNInput from "react-phone-number-input";
import flags from "react-phone-number-input/flags";

import { cn } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from "@/components/ui/command";
import type { InputProps } from "@/components/ui/input";
import { Input } from "@/components/ui/input";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/ui/popover";

type InputPhoneProps = Omit<
  React.InputHTMLAttributes<HTMLInputElement>,
  "onChange" | "value"
> &
  Omit<RPNInput.Props<typeof RPNInput.default>, "onChange"> & {
    onChange?: (value: RPNInput.Value) => void;
    allowWithoutPlus?: boolean;
    value?: string;
  };

const InputPhone: React.ForwardRefExoticComponent<InputPhoneProps> =
  React.forwardRef<React.ElementRef<typeof RPNInput.default>, InputPhoneProps>(
    (
      { className, onChange, allowWithoutPlus = false, value, ...props },
      ref,
    ) => {
      // Convert initial value to E.164 format if needed
      const formattedInitialValue = React.useMemo(() => {
        if (!value) return value;
        return value.startsWith("+") ? value : `+${value}`;
      }, [value]);

      // Handle the phone number formatting
      const handleChange = (newValue: RPNInput.Value) => {
        if (!newValue) {
          onChange?.(newValue);
          return;
        }

        const phoneString = newValue.toString();

        if (allowWithoutPlus) {
          // Remove the '+' prefix before sending the value to parent
          onChange?.(phoneString.replace(/^\+/, "") as RPNInput.Value);
        } else {
          // Keep the '+' prefix
          onChange?.(phoneString as RPNInput.Value);
        }
      };

      return (
        <RPNInput.default
          ref={ref}
          className={cn("flex gap-2", className)}
          flagComponent={FlagComponent}
          countrySelectComponent={CountrySelect}
          inputComponent={InputComponent}
          onChange={handleChange}
          value={formattedInitialValue}
          international
          withCountryCallingCode
          {...props}
        />
      );
    },
  );
InputPhone.displayName = "InputPhone";

const InputComponent = React.forwardRef<HTMLInputElement, InputProps>(
  ({ className, ...props }, ref) => {
    return (
      <Input
        className={cn(
          "bg-primary text-primary-foreground rounded-[8px] h-[55px] text-[16px]",
          "border border-secondary focus-visible:ring-secondary",
          className,
        )}
        {...props}
        ref={ref}
      />
    );
  },
);
InputComponent.displayName = "InputComponent";

interface CountrySelectOption {
  label: string;
  value: RPNInput.Country;
}

interface CountrySelectProps {
  disabled?: boolean;
  value: RPNInput.Country;
  onChange: (value: RPNInput.Country) => void;
  options: CountrySelectOption[];
}

function CountrySelect({
  disabled,
  value,
  onChange,
  options,
}: CountrySelectProps) {
  const handleSelect = React.useCallback(
    (country: RPNInput.Country) => onChange(country),
    [onChange],
  );

  // Filter out any option with empty value (which would be International)
  const filteredOptions = options.filter((option) => option.value === "MY");

  return (
    <Popover>
      <PopoverTrigger asChild>
        <Button
          type="button"
          variant="outline"
          className={cn(
            "flex items-center justify-between gap-2 rounded-[16px] bg-primary border-secondary h-[55px] w-[120px] px-3 text-primary-foreground hover:bg-gray-100 hover:text-primary-foreground",
            disabled && "opacity-50 cursor-not-allowed",
          )}
          disabled={disabled}
        >
          <div className="flex items-center gap-2">
            <FlagComponent country={value} countryName={value} />
            <span>{RPNInput.getCountryCallingCode(value)}</span>
          </div>
          <CaretSortIcon className="h-4 w-4 opacity-50" />
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-[300px] p-0">
        <Command>
          <CommandList
            className="bg-white text-primary"
            style={{ scrollbarWidth: "none" }}
          >
            <CommandInput placeholder="Search country..." />
            <CommandEmpty>No country found.</CommandEmpty>
            <CommandGroup className="bg-gray-100 text-primary">
              {filteredOptions.map((option) => (
                <CommandItem
                  className="gap-2"
                  key={option.value}
                  onSelect={() => handleSelect(option.value)}
                >
                  <FlagComponent
                    country={option.value}
                    countryName={option.label}
                  />
                  <span className="flex-1 text-sm">{option.label}</span>
                  <span className="text-sm">
                    {`+${RPNInput.getCountryCallingCode(option.value)}`}
                  </span>
                  <CheckIcon
                    className={cn(
                      "ml-auto size-4",
                      option.value === value ? "opacity-100" : "opacity-0",
                    )}
                  />
                </CommandItem>
              ))}
            </CommandGroup>
          </CommandList>
        </Command>
      </PopoverContent>
    </Popover>
  );
}

function FlagComponent({ country, countryName }: RPNInput.FlagProps) {
  const Flag = flags[country];

  return (
    <span className="flex h-4 w-6 overflow-hidden rounded-sm">
      {Flag && <Flag title={countryName} />}
    </span>
  );
}
FlagComponent.displayName = "FlagComponent";

export { InputPhone };
