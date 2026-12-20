import { apiFetch, apiJson } from '@/api/client'

/**
 * The assistant (phase PAI): what it can do for this person now, their
 * conversations, a question answered as a stream, and their rating of an
 * answer. The server checks every request; the screens only show or hide.
 */

async function getStatus() {
  const { data } = await apiJson('/ai/status', { skipLoading: true })
  return data && typeof data === 'object' ? data : { available: false, features: {} }
}

async function listConversations() {
  const { data } = await apiJson('/ai/conversations', { skipLoading: true })
  return Array.isArray(data?.items) ? data.items : []
}

async function getConversation(id) {
  const { data } = await apiJson(`/ai/conversations/${id}`, { skipLoading: true })
  return data
}

async function createConversation() {
  const { data } = await apiJson('/ai/conversations', {
    method: 'POST',
    json: {},
    skipLoading: true,
  })
  return data
}

async function deleteConversation(id) {
  await apiJson(`/ai/conversations/${id}`, { method: 'DELETE', skipLoading: true })
}

async function rateMessage(id, value, note = '') {
  const { data } = await apiJson(`/ai/messages/${id}/feedback`, {
    method: 'POST',
    json: { value, note: note || null },
    skipLoading: true,
  })
  return data
}

/**
 * Asks a question and reads the answer as it is written: `onEvent(name, data)`
 * for each server-sent event (start, tool, delta, error, done). A refusal
 * before anything streams (the layer off, the day's limit) throws with the
 * server's code, as every other request does.
 */
async function ask(conversationId, content, { onEvent, signal } = {}) {
  const response = await apiFetch(`/ai/conversations/${conversationId}/messages`, {
    method: 'POST',
    json: { content },
    headers: { Accept: 'text/event-stream' },
    skipLoading: true,
    signal,
  })
  if (!response.ok) {
    let body
    try {
      body = await response.json()
    } catch {
      body = {}
    }
    const error = new Error(body?.message || `HTTP ${response.status}`)
    error.status = response.status
    error.code = body?.code || ''
    error.details = body?.details || {}
    throw error
  }
  const reader = response.body.getReader()
  const decoder = new TextDecoder()
  let buffer = ''
  const flush = (block) => {
    let name = ''
    let data = ''
    for (const line of block.split(/\r?\n/)) {
      if (line.startsWith('event: ')) name = line.slice(7)
      else if (line.startsWith('data: ')) data += line.slice(6)
    }
    if (!name) return
    try {
      onEvent?.(name, data ? JSON.parse(data) : {})
    } catch {
      // A malformed event is skipped, not fatal.
    }
  }
  for (;;) {
    const { value, done } = await reader.read()
    if (done) break
    buffer += decoder.decode(value, { stream: true })
    let end = buffer.indexOf('\n\n')
    while (end !== -1) {
      flush(buffer.slice(0, end))
      buffer = buffer.slice(end + 2)
      end = buffer.indexOf('\n\n')
    }
  }
  if (buffer.trim()) flush(buffer)
}

export const aiService = {
  getStatus,
  listConversations,
  getConversation,
  createConversation,
  deleteConversation,
  rateMessage,
  ask,
}
