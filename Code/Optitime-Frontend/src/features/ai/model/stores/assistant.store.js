import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { aiService } from '@/features/ai/api/ai.service'

let localId = 0
const nextLocalId = () => `local-${(localId += 1)}`

/**
 * The assistant across every page (phase PAI): whether it is open, what the
 * server says this person may do with it, their conversations, and the one on
 * screen with the answer being written. One store, so the panel keeps its
 * place while the person moves between screens.
 */
export const useAssistantStore = defineStore('assistant', () => {
  const status = ref(null)
  const open = ref(false)
  const showHistory = ref(false)
  const conversations = ref([])
  const conversationId = ref('')
  const messages = ref([])
  const streaming = ref(false)
  /** The tools being consulted for the answer being written: [{ name, phase, ok }] */
  const tools = ref([])
  /** A refusal before anything streamed: { code, message, details } */
  const refusal = ref(null)
  let controller = null

  const available = computed(() =>
    Boolean(status.value?.available && status.value?.features?.assistant?.enabled),
  )
  const remaining = computed(() => status.value?.features?.assistant?.remaining ?? null)
  const dailyLimit = computed(() => status.value?.features?.assistant?.daily_limit ?? 0)
  const suggestions = computed(() => status.value?.suggestions ?? [])
  const provider = computed(() => status.value?.provider || '')

  async function refreshStatus() {
    try {
      status.value = await aiService.getStatus()
    } catch {
      status.value = { available: false, features: {} }
    }
    return status.value
  }

  async function loadConversations() {
    try {
      conversations.value = await aiService.listConversations()
    } catch {
      conversations.value = []
    }
  }

  async function openConversation(id) {
    if (streaming.value) return
    const data = await aiService.getConversation(id)
    conversationId.value = `${data.id}`
    messages.value = Array.isArray(data.messages) ? data.messages : []
    refusal.value = null
    showHistory.value = false
  }

  function newConversation() {
    if (streaming.value) return
    conversationId.value = ''
    messages.value = []
    refusal.value = null
    tools.value = []
    showHistory.value = false
  }

  async function removeConversation(id) {
    await aiService.deleteConversation(id)
    conversations.value = conversations.value.filter((row) => `${row.id}` !== `${id}`)
    if (`${conversationId.value}` === `${id}`) newConversation()
  }

  async function send(text) {
    const content = `${text || ''}`.trim()
    if (!content || streaming.value) return false
    refusal.value = null
    tools.value = []
    const question = { id: nextLocalId(), role: 'user', content, pending: true }
    const answer = {
      id: nextLocalId(),
      role: 'assistant',
      content: '',
      tools: [],
      cards: [],
      status: 'ok',
      pending: true,
    }
    messages.value = [...messages.value, question, answer]
    streaming.value = true
    controller = new AbortController()
    try {
      if (!conversationId.value) {
        const created = await aiService.createConversation()
        conversationId.value = `${created.id}`
      }
      await aiService.ask(conversationId.value, content, {
        signal: controller.signal,
        onEvent: (name, data) => handle(name, data, question, answer),
      })
      return true
    } catch (error) {
      if (error?.name === 'AbortError') {
        // Stopped by the person: the server still finishes and keeps the answer.
        settle(answer, { status: 'stopped' })
        return false
      }
      // Refused before the stream began: the layer off, the day's limit, the budget.
      messages.value = messages.value.filter((row) => row !== answer && row !== question)
      refusal.value = {
        code: error?.code || error?.data?.code || '',
        message: error?.message || '',
        details: error?.details || error?.data?.details || {},
      }
      if (error?.status === 429 || error?.status === 403 || error?.status === 503) refreshStatus()
      return false
    } finally {
      streaming.value = false
      controller = null
      question.pending = false
      answer.pending = false
      loadConversations()
    }
  }

  /** Changes the answer on screen in place. */
  function patch(answer, values) {
    const index = messages.value.findIndex((row) => row.id === answer.id)
    if (index !== -1) messages.value[index] = { ...messages.value[index], ...values }
  }

  function settle(answer, values) {
    patch(answer, { ...values, pending: false })
  }

  function handle(name, data, question, answer) {
    const find = () => messages.value.find((row) => row.id === answer.id) ?? answer
    if (name === 'start') {
      const asked = data?.question
      if (asked?.id) {
        messages.value = messages.value.map((row) =>
          row.id === question.id ? { ...asked, pending: false } : row,
        )
      }
      return
    }
    if (name === 'tool') {
      const rest = tools.value.filter((row) => row.name !== data.name)
      tools.value = [
        ...rest,
        { name: data.name, phase: data.phase, ok: data.ok, status: data.status },
      ]
      return
    }
    if (name === 'delta') {
      patch(answer, { content: `${find().content || ''}${data?.text || ''}` })
      return
    }
    if (name === 'error') {
      settle(answer, { status: 'error', error_code: data?.code, error_message: data?.message })
      return
    }
    if (name === 'done') {
      const kept = data?.message
      const index = messages.value.findIndex((row) => row.id === answer.id)
      if (kept?.id && index !== -1) {
        const errorMessage = messages.value[index].error_message
        messages.value = [
          ...messages.value.slice(0, index),
          { ...kept, error_message: errorMessage, pending: false },
          ...messages.value.slice(index + 1),
        ]
      }
      if (status.value?.features?.assistant && data?.remaining !== undefined) {
        status.value.features.assistant.remaining = data.remaining
      }
      tools.value = []
    }
  }

  function stop() {
    controller?.abort()
  }

  async function rate(message, value) {
    const next = message.feedback === value ? 0 : value
    const saved = await aiService.rateMessage(message.id, next)
    messages.value = messages.value.map((row) =>
      row.id === message.id ? { ...row, feedback: saved.feedback } : row,
    )
  }

  /** Everything forgotten: another person signs in on this browser. */
  function reset() {
    stop()
    status.value = null
    open.value = false
    showHistory.value = false
    conversations.value = []
    conversationId.value = ''
    messages.value = []
    tools.value = []
    refusal.value = null
  }

  return {
    status,
    open,
    showHistory,
    conversations,
    conversationId,
    messages,
    streaming,
    tools,
    refusal,
    available,
    remaining,
    dailyLimit,
    suggestions,
    provider,
    refreshStatus,
    loadConversations,
    openConversation,
    newConversation,
    removeConversation,
    send,
    stop,
    rate,
    reset,
  }
})
