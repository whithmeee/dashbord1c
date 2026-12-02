import { useId, useState, type ComponentProps } from 'react'
import { Select } from '../../shared/ui/select'
import './automation-select.css'

type Props = Pick<ComponentProps<typeof Select>, 'options' | 'name' | 'disabled' | 'required' | 'placeholder'> & {
  label: string
  defaultValue?: string
  value?: string
  onValueChange?: (value: string) => void
}

export function AutomationSelect({ label, options, defaultValue = '', value, onValueChange, ...props }: Props) {
  const id = useId()
  const [selection, setSelection] = useState(defaultValue)
  const selectedValue = value ?? (options.some((option) => option.value === selection) ? selection : defaultValue)

  return (
    <div className="automation-select-field">
      <label htmlFor={id}>{label}</label>
      <Select
        {...props}
        ariaLabel={label}
        id={id}
        options={options}
        value={selectedValue}
        onValueChange={onValueChange ?? setSelection}
        className="automation-select-trigger"
        contentClassName="automation-select-content"
      />
    </div>
  )
}
