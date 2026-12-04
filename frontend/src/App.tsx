import { useState } from 'react'
import { readWorkLink } from './features/navigation/work-link'
import { SidebarLayout } from './features/navigation/sidebar/sidebar-layout'
import { MobileNavigation } from './features/navigation/sidebar/mobile-navigation'
import { Sidebar } from './features/navigation/sidebar/sidebar'
import { useSectionAccess } from './modules/auth/react/use-section-access'
import { SectionNotFound } from './features/navigation/section-not-found'
import { useSidebar } from './features/navigation/sidebar/use-sidebar'
import { Chat } from './modules/chat/components/chat'
import { useChat } from './modules/chat/hooks/use-chat'
import { resetChat } from './modules/chat/chat-runtime'
import { Dashboard } from './modules/dashboard/dashboard'
import { Cabinet } from './modules/cabinet/cabinet'
import { resetCabinetDashboard } from './modules/cabinet/cabinet-runtime'
import { DataQualityPage } from './modules/data-quality/presentation/data-quality-page'
import { resetDataQuality } from './modules/data-quality/data-quality-runtime'
import { resetIntegrations } from './modules/integrations/integrations-runtime'
import { DocumentsPage } from './modules/documents/presentation/documents-page'
import { resetDocuments } from './modules/documents/documents-runtime'
import { MonthClosePage } from './modules/month-close/presentation/month-close-page'
import { resetMonthClose } from './modules/month-close/month-close-runtime'
import { ReceivablesPage } from './modules/receivables/presentation/receivables-page'
import { resetReceivables } from './modules/receivables/receivables-runtime'
import { PayablesPage } from './modules/payables/presentation/payables-page'
import { resetPayables } from './modules/payables/payables-runtime'
import { AutomationPage } from './modules/automation/automation-page'
import './App.css'

type AppProps = {
  onLogout: () => Promise<void>
  logoutError?: string
}

function App({ onLogout, logoutError }: AppProps) {
  const access = useSectionAccess()
  const [workLink] = useState(() => readWorkLink(typeof window === 'undefined' ? '' : window.location.search))
  const sidebar = useSidebar(access, workLink?.section)
  const isActiveSectionVisible = sidebar.visibleSections.some(({ id }) => sidebar.isSectionActive(id))
  const isCabinetActive = sidebar.isSectionActive('cabinet')
  const isChatActive = sidebar.isSectionActive('chat')
  const isDashboardActive = sidebar.isSectionActive('dashboards')
  const isDataQualityActive = sidebar.isSectionActive('data-quality')
  const isDocumentsActive = sidebar.isSectionActive('documents')
  const isMonthCloseActive = sidebar.isSectionActive('month-close')
  const isReceivablesActive = sidebar.isSectionActive('receivables')
  const isPayablesActive = sidebar.isSectionActive('payables')
  const isAutomationActive = sidebar.isSectionActive('automation')
  const chat = useChat(isChatActive)

  return (
    <div className="application-shell">
      <div className="application-body">
        <SidebarLayout open={sidebar.isSidebarOpen}>
          <Sidebar
            controller={sidebar}
            onLogout={async () => {
              resetCabinetDashboard()
              resetChat()
              resetDataQuality()
              resetIntegrations()
              resetDocuments()
              resetMonthClose()
              resetReceivables()
              resetPayables()
              await onLogout()
            }}
            logoutError={logoutError}
          />
        </SidebarLayout>
        <main
          className={`application-content${isChatActive ? ' application-content-chat' : ''}${isDashboardActive ? ' application-content-dashboard' : ''}${isCabinetActive ? ' application-content-cabinet' : ''}${isDataQualityActive ? ' application-content-data-quality' : ''}${isDocumentsActive ? ' application-content-documents' : ''}${isMonthCloseActive || isReceivablesActive || isPayablesActive || isAutomationActive ? ' application-content-month-close' : ''}`}
        >
          {!isActiveSectionVisible ? (
            <SectionNotFound onBack={() => sidebar.selectSection('cabinet')} />
          ) : isChatActive ? (
            <Chat controller={chat} onOpenDocuments={sidebar.isSectionVisible('documents') ? () => sidebar.selectSection('documents') : undefined} />
          ) : isDashboardActive ? (
            <Dashboard
              target={workLink?.section === 'dashboards' ? workLink : undefined}
              onBack={() => sidebar.selectSection('cabinet')}
              expanded={!sidebar.isSidebarOpen}
              onToggleExpanded={sidebar.toggleSidebar}
            />
          ) : isDataQualityActive ? (
            <DataQualityPage />
          ) : isDocumentsActive ? (
            <DocumentsPage target={workLink?.section === 'documents' ? workLink : undefined} />
          ) : isMonthCloseActive ? (
            <MonthClosePage target={workLink?.section === 'month-close' ? workLink : undefined} />
          ) : isReceivablesActive ? (
            <ReceivablesPage target={workLink?.section === 'receivables' ? workLink : undefined} />
          ) : isPayablesActive ? (
            <PayablesPage />
          ) : isAutomationActive ? (
            <AutomationPage />
          ) : isCabinetActive ? (
            <Cabinet />
          ) : (
            <div className="application-heading">
              <span className="application-eyebrow">Раздел</span>
              <h1>{sidebar.activeSectionLabel}</h1>
              <p>Раздел скоро появится в приложении</p>
            </div>
          )}
        </main>
      </div>
      <MobileNavigation controller={sidebar} />
    </div>
  )
}

export default App
