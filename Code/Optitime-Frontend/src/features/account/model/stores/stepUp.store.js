import { defineStore } from 'pinia'
import { ref } from 'vue'

/**
 * The "confirm it is you" dialog, opened by the API client whenever the server
 * answers AUTH_STEP_UP_REQUIRED. `request()` resolves true once the person has
 * confirmed (the client then repeats the refused request) and false when they
 * cancel. Requests that arrive while it is open share the same answer.
 */
export const useStepUpStore = defineStore('stepUp', () => {
  const open = ref(false)
  /** 'password' | 'two_factor' — what the server will accept. */
  const method = ref('password')
  let waiting = []

  function request(nextMethod = 'password') {
    method.value = nextMethod === 'two_factor' ? 'two_factor' : 'password'
    open.value = true
    return new Promise((resolve) => {
      waiting.push(resolve)
    })
  }

  function settle(confirmed) {
    open.value = false
    const resolvers = waiting
    waiting = []
    resolvers.forEach((resolve) => resolve(Boolean(confirmed)))
  }

  return { open, method, request, settle }
})
