import * as React from "react"
import { ChevronLeft, ChevronRight } from "lucide-react"
import { DayPicker, type DropdownProps } from "react-day-picker"

import { cn } from "@/lib/utils"
import { buttonVariants } from "@/components/ui/button"

import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select"

export type CalendarProps = React.ComponentProps<typeof DayPicker>

/**
 * Month / year dropdown for the calendar caption, rendered with the shadcn
 * Select instead of a native <select>.
 */
function CalendarDropdown({
    value,
    onChange,
    children,
    name,
}: DropdownProps) {
    const options = React.Children.toArray(children) as React.ReactElement<
        React.HTMLProps<HTMLOptionElement>
    >[]
    const selected = options.find((option) => option.props.value === value)

    return (
        <Select
            value={String(value)}
            onValueChange={(next) => {
                onChange?.({
                    target: { value: next, name },
                } as React.ChangeEvent<HTMLSelectElement>)
            }}
        >
            <SelectTrigger
                size="sm"
                aria-label={name === "months" ? "Month" : "Year"}
                className="h-8 gap-1 px-2 text-sm font-medium"
            >
                <SelectValue>{selected?.props.children}</SelectValue>
            </SelectTrigger>
            <SelectContent className="max-h-64">
                {options.map((option) => (
                    <SelectItem
                        key={String(option.props.value)}
                        value={String(option.props.value)}
                        disabled={option.props.disabled}
                    >
                        {option.props.children}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    )
}

function Calendar({
    className,
    classNames,
    showOutsideDays = true,
    ...props
}: CalendarProps) {
    return (
        <DayPicker
            showOutsideDays={showOutsideDays}
            captionLayout="dropdown-buttons"
            components={{ Dropdown: CalendarDropdown }}
            fromYear={2000}
            toYear={new Date().getFullYear() + 10}
            className={cn("p-3", className)}
            classNames={{
                months: "flex flex-col sm:flex-row space-y-4 sm:space-x-4 sm:space-y-0",
                month: "space-y-4",
                caption: "flex justify-center pt-1 relative items-center",
                caption_label: "hidden",
                caption_dropdowns: "flex items-center justify-center gap-1.5",
                dropdown:
                    "h-8 cursor-pointer rounded-md border border-input bg-background px-2 text-sm font-medium text-foreground shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring",
                dropdown_month: "relative",
                dropdown_year: "relative",
                vhidden: "sr-only",
                nav: "space-x-1 flex items-center",
                nav_button: cn(
                    buttonVariants({ variant: "outline" }),
                    "h-7 w-7 bg-transparent p-0 opacity-50 hover:opacity-100",
                ),
                nav_button_previous: "absolute left-1",
                nav_button_next: "absolute right-1",
                table: "w-full border-collapse space-y-1",
                head_row: "flex",
                head_cell:
                    "text-muted-foreground rounded-md w-9 font-normal text-[0.8rem]",
                row: "flex w-full mt-2",
                cell: "h-9 w-9 text-center text-sm p-0 relative [&:has([aria-selected].day-range-end)]:rounded-r-md [&:has([aria-selected].day-outside)]:bg-accent/50 [&:has([aria-selected])]:bg-accent first:[&:has([aria-selected])]:rounded-l-md last:[&:has([aria-selected])]:rounded-r-md focus-within:relative focus-within:z-20",
                day: cn(
                    buttonVariants({ variant: "ghost" }),
                    "h-9 w-9 p-0 font-normal aria-selected:opacity-100",
                ),
                day_selected:
                    "bg-primary text-primary-foreground hover:bg-primary hover:text-primary-foreground focus:bg-primary focus:text-primary-foreground",
                day_today: "bg-accent text-accent-foreground",
                day_outside:
                    "day-outside text-muted-foreground opacity-50 aria-selected:bg-accent/50 aria-selected:text-muted-foreground aria-selected:opacity-30",
                day_disabled: "text-muted-foreground opacity-50",
                day_range_middle:
                    "aria-selected:bg-accent aria-selected:text-accent-foreground",
                day_hidden: "invisible",
                ...classNames,
            }}
            {...props}
        />
    )
}

export { Calendar }