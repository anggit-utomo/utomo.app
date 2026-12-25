import type { VariantProps } from "class-variance-authority"
import { cva } from "class-variance-authority"

export { default as Badge } from "./Badge.vue"

export const badgeVariants = cva(
  "group/badge inline-flex h-5 w-fit shrink-0 items-center justify-center gap-1 overflow-hidden rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap tabular-nums transition-[color,background-color,box-shadow] duration-150 ease-out focus-visible:outline-2 focus-visible:outline-solid focus-visible:outline-offset-2 focus-visible:outline-ring has-data-[icon=inline-end]:pr-1.5 has-data-[icon=inline-start]:pl-1.5 aria-invalid:ring-1 aria-invalid:ring-destructive [&>svg]:pointer-events-none [&>svg]:size-3!",
  {
    variants: {
      variant: {
        default:
          "bg-primary text-primary-foreground shadow-primary [a&]:hover:bg-[color-mix(in_oklab,var(--primary)_93%,var(--primary-foreground))]",
        secondary:
          "bg-secondary text-foreground shadow-button [a&]:hover:bg-[color-mix(in_oklab,var(--secondary)_96%,var(--foreground))]",
        destructive:
          "bg-red-50 text-red-700 shadow-badge dark:bg-red-950 dark:text-red-300",
        success:
          "bg-green-50 text-green-700 shadow-badge dark:bg-green-950 dark:text-green-300",
        warning:
          "bg-amber-50 text-amber-800 shadow-badge dark:bg-amber-950 dark:text-amber-300",
        info:
          "bg-blue-50 text-blue-700 shadow-badge dark:bg-blue-950 dark:text-blue-300",
        outline:
          "bg-secondary text-foreground shadow-button [a&]:hover:bg-[color-mix(in_oklab,var(--secondary)_96%,var(--foreground))]",
        ghost:
          "hover:bg-muted hover:text-muted-foreground dark:hover:bg-muted/50",
        link: "text-primary link-underline",
      },
    },
    defaultVariants: {
      variant: "default",
    },
  },
)
export type BadgeVariants = VariantProps<typeof badgeVariants>
