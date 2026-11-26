import { Select } from '../../../shared/ui/select'
import { AnimatedThemeToggler } from '../../../shared/ui/animated-theme-toggler'
import type { SidebarController } from './use-sidebar'
import './mobile-navigation.css'

export function MobileNavigation({
  controller,
}: {
  controller: SidebarController
}) {
  const active = controller.visibleSections.find(({ id }) =>
    controller.isSectionActive(id),
  )

  return (
    <div className="mobile-navigation">
      <span className="mobile-navigation-brand">Osminog Project</span>
      <div className="mobile-navigation-select">
        <Select
          ariaLabel="Раздел приложения"
          className="mobile-navigation-trigger"
          value={active?.id ?? ''}
          onValueChange={(value) => {
            const section = controller.visibleSections.find(
              ({ id }) => id === value,
            )
            if (section) controller.selectSection(section.id)
          }}
          testId="mobile-navigation"
          options={controller.visibleSections.map(({ id, label }) => ({ value: id, label }))}
        />
      </div>
      <AnimatedThemeToggler />
    </div>
  )
}
