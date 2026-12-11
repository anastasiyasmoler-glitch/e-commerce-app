import { type FormEvent, type KeyboardEvent, useEffect, useMemo, useState } from 'react'
import toast from 'react-hot-toast'
import type { ConversationMessage } from '@/api/recommendationApi'
import { apiErrorMessage } from '@/api/http'
import {
  CHAT_MESSAGE_MAX_LENGTH,
  CHAT_SUGGESTED_PROMPTS,
  readStoredConversationId,
  writeStoredConversationId,
} from '@/lib/chat/conversationStorage'
import {
  useConversationHistory,
  useEndChatConversation,
  useSendChatMessage,
} from '@/hooks/useRecommendationChat'
import type { ChatTurn } from '@/lib/chat/chatTurn'
import { mergeChatTurns } from '@/lib/chat/mergeChatTurns'
import { useQueryClient } from '@tanstack/react-query'
import { recommendationKeys } from '@/api/recommendationApi'

export type { ChatTurn } from '@/lib/chat/chatTurn'

function messagesToTurns(messages: ConversationMessage[]): ChatTurn[] {
  return messages.map((message, index) => ({
    id: `${message.created_at}-${index}-${message.role}`,
    role: message.role,
    content: message.content,
  }))
}

export function useChatThread(storeId: number, storeName: string) {
  const queryClient = useQueryClient()
  const [conversationId, setConversationId] = useState(() => readStoredConversationId(storeId))
  const [sessionTurns, setSessionTurns] = useState<ChatTurn[]>([])
  const [draft, setDraft] = useState('')

  const historyQuery = useConversationHistory(conversationId)
  const sendChat = useSendChatMessage()
  const endChat = useEndChatConversation()

  const busy = sendChat.isPending

  const historyInvalid =
    historyQuery.isError ||
    (historyQuery.isSuccess &&
      historyQuery.data !== undefined &&
      historyQuery.data.store_id !== storeId)

  useEffect(() => {
    if (historyInvalid && conversationId !== null) {
      writeStoredConversationId(storeId, null)
    }
  }, [conversationId, historyInvalid, storeId])

  const restoredTurns = useMemo(() => {
    if (historyInvalid || !historyQuery.isSuccess || historyQuery.data === undefined) {
      return []
    }

    return messagesToTurns(historyQuery.data.messages)
  }, [historyInvalid, historyQuery.data, historyQuery.isSuccess])

  const turns = useMemo(
    () => mergeChatTurns(restoredTurns, sessionTurns),
    [restoredTurns, sessionTurns],
  )

  const activeConversationId = historyInvalid ? null : conversationId

  const restoringHistory =
    conversationId !== null &&
    !historyInvalid &&
    (historyQuery.isPending || (historyQuery.isFetching && sessionTurns.length === 0 && restoredTurns.length === 0))

  async function submitMessage(rawMessage: string) {
    const message = rawMessage.trim()
    if (!message || busy || restoringHistory) {
      return
    }
    if (message.length > CHAT_MESSAGE_MAX_LENGTH) {
      toast.error(`Message must be at most ${CHAT_MESSAGE_MAX_LENGTH} characters.`)
      return
    }

    setDraft('')

    const userTurn: ChatTurn = {
      id: crypto.randomUUID(),
      role: 'user',
      content: message,
    }
    setSessionTurns((current) => [...current, userTurn])

    try {
      const response = await sendChat.mutateAsync({
        message,
        store_id: storeId,
        conversation_id: activeConversationId,
      })

      setConversationId(response.conversation_id)
      writeStoredConversationId(storeId, response.conversation_id)

      void queryClient.invalidateQueries({
        queryKey: recommendationKeys.conversation(response.conversation_id),
      })

      setSessionTurns((current) => [
        ...current,
        {
          id: crypto.randomUUID(),
          role: 'assistant',
          content: response.answer,
          products: response.products.length > 0 ? response.products : undefined,
        },
      ])
    } catch (error) {
      setSessionTurns((current) => current.filter((turn) => turn.id !== userTurn.id))
      setDraft(message)
      toast.error(apiErrorMessage(error))
    }
  }

  function onSubmit(event: FormEvent) {
    event.preventDefault()
    void submitMessage(draft)
  }

  function onComposerKeyDown(event: KeyboardEvent<HTMLTextAreaElement>) {
    if (event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault()
      void submitMessage(draft)
    }
  }

  async function onClearConversation() {
    if (endChat.isPending) {
      return
    }

    const idToDelete = conversationId

    if (idToDelete) {
      try {
        await endChat.mutateAsync(idToDelete)
      } catch {
        // Local reset even if server already purged the context.
      }
    }

    setSessionTurns([])
    setConversationId(null)
    writeStoredConversationId(storeId, null)
    toast.success('Conversation ended. You can start a new one.')
  }

  return {
    storeName,
    turns,
    draft,
    setDraft,
    busy,
    restoringHistory,
    busyEnding: endChat.isPending,
    suggestedPrompts: CHAT_SUGGESTED_PROMPTS,
    messageMaxLength: CHAT_MESSAGE_MAX_LENGTH,
    showNewConversation: turns.length > 0 || activeConversationId !== null,
    submitMessage,
    onSubmit,
    onComposerKeyDown,
    onClearConversation,
  }
}