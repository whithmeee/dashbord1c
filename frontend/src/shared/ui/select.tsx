import * as SelectPrimitive from '@radix-ui/react-select'
import { Check, ChevronDown } from 'lucide-react'
import './select.css'

export type SelectOption = {
  readonly value: string
  readonly label: string
}

export function Select({
  value,
  options,
  ariaLabel,
  onValueChange,
  className,
  contentClassName,
  disabled = false,
  id,
  name,
  placeholder,
  required = false,
  testId,
}: {
  value: string
  options: readonly SelectOption[]
  ariaLabel: string
  onValueChange: (value: string) => void
  className?: string
  contentClassName?: string
  disabled?: boolean
  id?: string
  name?: string
  placeholder?: string
  required?: boolean
  testId?: string
}) {
  const selectedLabel = options.find((option) => option.value === value)?.label

  return (
    <SelectPrimitive.Root
      value={value}
      onValueChange={onValueChange}
      disabled={disabled}
      name={name}
      required={required}
    >
      <SelectPrimitive.Trigger
        className={`ui-select-trigger${className ? ` ${className}` : ''}`}
        id={id}
        aria-label={ariaLabel}
        data-testid={testId}
      >
        <SelectPrimitive.Value placeholder={placeholder}>{selectedLabel}</SelectPrimitive.Value>
        <SelectPrimitive.Icon className="ui-select-icon"><ChevronDown size={16} /></SelectPrimitive.Icon>
      </SelectPrimitive.Trigger>
      <SelectPrimitive.Portal>
        <SelectPrimitive.Content
          className={`ui-select-content${contentClassName ? ` ${contentClassName}` : ''}`}
          position="popper"
          sideOffset={6}
        >
          <SelectPrimitive.Viewport className="ui-select-viewport">
            {options.map((option) => (
              <SelectPrimitive.Item className="ui-select-item" key={option.value} value={option.value}>
                <SelectPrimitive.ItemText>{option.label}</SelectPrimitive.ItemText>
                <SelectPrimitive.ItemIndicator className="ui-select-indicator"><Check size={15} /></SelectPrimitive.ItemIndicator>
              </SelectPrimitive.Item>
            ))}
          </SelectPrimitive.Viewport>
        </SelectPrimitive.Content>
      </SelectPrimitive.Portal>
    </SelectPrimitive.Root>
  )
}
