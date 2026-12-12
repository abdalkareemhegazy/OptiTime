import { defineStore } from 'pinia'
import { ref } from 'vue'

/**
 * Links the sidebar's sub-menus to the sections of the page they belong to.
 *
 * The page publishes which section is in view (`active`) so the sidebar can
 * highlight it, and the sidebar publishes `request` when a sub-item is
 * clicked so the page scrolls there — even if the URL did not change.
 */
export const useSectionNavStore = defineStore('sectionNav', () => {
  const active = ref('')
  const request = ref(null)

  function setActive(sectionId) {
    active.value = sectionId || ''
  }

  function requestSection(sectionId) {
    // A fresh object every time, so re-clicking the same item still fires.
    request.value = { id: sectionId, at: Date.now() }
  }

  return { active, request, setActive, requestSection }
})
