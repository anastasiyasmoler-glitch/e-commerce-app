import type { ChatTurn } from '@/lib/chat/chatTurn'

function sameTurn(a: ChatTurn, b: ChatTurn): boolean {
  return a.role === b.role && a.content === b.content
}

/**
 * History from the API and optimistic session turns can overlap after the first reply.
 * Prefer server turns but keep product cards from the session assistant row when needed.
 */
export function mergeChatTurns(restored: ChatTurn[], session: ChatTurn[]): ChatTurn[] {
  if (session.length === 0) {
    return restored
  }
  if (restored.length === 0) {
    return session
  }

  const merged = [...restored]

  for (const turn of session) {
    const matchIndex = merged.findIndex((existing) => sameTurn(existing, turn))

    if (matchIndex === -1) {
      merged.push(turn)
      continue
    }

    if (turn.role === 'assistant' && turn.products?.length && !merged[matchIndex].products?.length) {
      merged[matchIndex] = turn
    }
  }

  return merged
}