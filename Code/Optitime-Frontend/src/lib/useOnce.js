import { ref, watch } from 'vue'

/**
 * Whether something was ever asked for: false until the first time, then true
 * for good. For a part of the screen whose code is only fetched once it is
 * wanted, and that stays from then on, so it can leave as it came.
 *
 * @param {() => any} asked
 */
export function useOnce(asked) {
  const ever = ref(false)
  watch(asked, (now) => (ever.value ||= Boolean(now)), { immediate: true })
  return ever
}
