export function DashboardGlassBackground() {
  return (
    <div className="dashboard-glass-background" aria-hidden="true">
      <svg className="dashboard-dotted-grid" width="100%" height="100%" xmlns="http://www.w3.org/2000/svg">
        <defs>
          <pattern id="dashboard-dotted-grid" width="30" height="30" patternUnits="userSpaceOnUse">
            <circle cx="2" cy="2" r="1" />
          </pattern>
        </defs>
        <rect width="100%" height="100%" fill="url(#dashboard-dotted-grid)" />
      </svg>
      <div className="dashboard-glass-surface" />
      <div className="dashboard-glass-shadow" />
    </div>
  )
}
