import {
  useCallback,
  useEffect,
  useRef,
  useState,
  useSyncExternalStore,
  type FormEvent,
  type KeyboardEvent,
} from 'react'
import { authSessionStore } from '../../auth/react/auth-runtime'
import { integrationOptionsStore, resetIntegrations } from '../../integrations/integrations-runtime'
import type { IntegrationsState } from '../../integrations/application/integrations-store'
import { chatStore } from '../chat-runtime'
import { getSelectedSendFailure } from '../application/chat-send-failure'
import type { ChatState } from '../application/chat-store'
import { mapChatStateToView, prepareChatDraft } from '../model/chat-view-model'
import type { ChatMessage } from '../model/chat-message'

export function useChat(enabled = true) {
  const chatState = useSyncExternalStore(chatStore.subscribe, chatStore.getSnapshot, chatStore.getSnapshot)
  const integrationsState = useSyncExternalStore(integrationOptionsStore.subscribe, integrationOptionsStore.getSnapshot, integrationOptionsStore.getSnapshot)
  const authState = useSyncExternalStore(authSessionStore.subscribe, authSessionStore.getSnapshot, authSessionStore.getSnapshot)
  const [draft, setDraft] = useState('')
  const [selectedIntegrationId, setSelectedIntegrationId] = useState<number>()
  const conversationEndRef = useRef<HTMLDivElement>(null)
  const previousSessionKey = useRef<string>()
  const sessionKey = getSessionKey(authState)

  useEffect(() => {
    if (!sessionKey) {
      previousSessionKey.current = undefined
      chatStore.reset()
      resetIntegrations()
      setDraft('')
      return
    }

    if (previousSessionKey.current !== sessionKey) {
      previousSessionKey.current = sessionKey
      chatStore.reset()
      resetIntegrations()
      setDraft('')
    }

    if (enabled) {
      void chatStore.loadChats()
      void integrationOptionsStore.load()
    }
  }, [enabled, sessionKey])

  useEffect(() => {
    if (integrationsState.status !== 'success') return
    const active = integrationsState.items.find((item) => item.status === 'active')
    if (selectedIntegrationId === undefined || !integrationsState.items.some((item) => item.id === selectedIntegrationId && item.status === 'active')) {
      setSelectedIntegrationId(active?.id)
    }
  }, [integrationsState, selectedIntegrationId])

  const sendMessage = useCallback(async () => {
    const decision = prepareChatDraft(draft)
    if (decision.kind === 'empty') return
    const needsChat = chatStore.getSnapshot().selectedChatId === undefined
    if (needsChat && selectedIntegrationId === undefined) return

    setDraft('')
    const restoreDraft = () => setDraft((current) => current || decision.text)
    if (needsChat) {
      await chatStore.createChat({ integrationId: selectedIntegrationId! })
      if (chatStore.getSnapshot().selectedChatId === undefined) {
        restoreDraft()
        return
      }
    }

    await chatStore.sendMessage({ content: decision.text })
    const failure = getSelectedSendFailure(chatStore.getSnapshot())
    if (failure && failure.operationStatus === undefined && !failure.retry) restoreDraft()
  }, [draft, selectedIntegrationId])

  const submitMessage = useCallback((event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    void sendMessage()
  }, [sendMessage])

  const submitMessageFromKeyboard = useCallback((event: KeyboardEvent<HTMLTextAreaElement>) => {
    if (event.key !== 'Enter' || event.shiftKey) return
    event.preventDefault()
    void sendMessage()
  }, [sendMessage])

  const createChat = useCallback(async () => {
    if (selectedIntegrationId === undefined) return
    await chatStore.createChat({ integrationId: selectedIntegrationId })
  }, [selectedIntegrationId])

  const streamedLength = chatState.sending.status === 'sending' ? chatState.sending.answer.length : 0

  useEffect(() => {
    conversationEndRef.current?.scrollIntoView({ behavior: streamedLength > 0 ? 'auto' : 'smooth' })
  }, [chatState.messages, chatState.sending.status, streamedLength])

  return {
    chatState,
    integrationsState,
    chats: chatItems(chatState),
    messages: viewMessages(chatState),
    selectedChatId: chatState.selectedChatId,
    selectedIntegrationId,
    setSelectedIntegrationId,
    createChat,
    refreshChats: chatStore.loadChats,
    selectChat: chatStore.selectChat,
    renameChat: chatStore.updateChat,
    deleteChat: chatStore.deleteChat,
    refreshMessages: chatStore.refreshMessages,
    sendFailure: getSelectedSendFailure(chatState),
    retryMessage: chatStore.retryMessage,
    checkMessageRequest: chatStore.checkMessageRequest,
    conversationEndRef,
    draft,
    setDraft,
    isSendDisabled: (!chatState.selectedChatId && selectedIntegrationId === undefined) || chatState.sending.status === 'sending' || prepareChatDraft(draft).kind === 'empty',
    isSending: chatState.sending.status === 'sending',
    isThinking: chatState.sending.status === 'sending' && chatState.sending.answer === '',
    thinkingLabel: chatState.sending.status === 'sending' ? chatState.sending.label : undefined,
    submitMessage,
    submitMessageFromKeyboard,
    chooseAnswer: (choice: string) => chatStore.sendMessage({ content: choice }),
  }
}

function chatItems(state: ChatState) {
  return state.chats.status === 'success' ? state.chats.items : []
}

function viewMessages(state: ChatState): readonly ChatMessage[] {
  return mapChatStateToView(state)
}

function getSessionKey(state: ReturnType<typeof authSessionStore.getSnapshot>): string | undefined {
  if (state.status !== 'authenticated-client') return undefined
  return `${state.session.type}:${state.session.account.id}`
}

export type ChatController = ReturnType<typeof useChat>
export type ChatUiIntegrationsState = IntegrationsState
