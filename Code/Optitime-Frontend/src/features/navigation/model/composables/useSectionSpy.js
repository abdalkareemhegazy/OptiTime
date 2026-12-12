import { onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useSectionNavStore } from '@/features/navigation/model/stores/sectionNav.store'
import { useUiStore } from '@/store/ui.store'

/**
 * Scroll-spy and reveal-on-scroll for a page made of anchored sections, tied
 * to the sidebar's sub-items (the same behaviour as the personal settings
 * page): the sidebar highlights the section in view, clicking a sub-item
 * scrolls to it, and cards fade in as they enter the view.
 *
 * Sections are elements with `id="<prefix><key>"` and a `data-reveal` mark.
 *
 * @param {{ rootEl: import('vue').Ref<HTMLElement|null>, keys: () => string[], prefix: string }} options
 */
export function useSectionSpy({ rootEl, keys, prefix }) {
  const route = useRoute()
  const uiStore = useUiStore()
  const sectionNav = useSectionNavStore()

  const active = ref(keys()[0] ?? '')
  const revealed = reactive(new Set())
  const revealDelay = reactive({})

  let scroller = null
  let observer = null
  let frame = 0
  let lockedUntil = 0

  const node = (key) => document.getElementById(`${prefix}${key}`)

  function measure() {
    frame = 0
    const list = keys()
    if (!scroller || !list.length || performance.now() < lockedUntil) return
    const overflow = scroller.scrollHeight - scroller.clientHeight
    if (overflow > 8 && scroller.scrollTop >= overflow - 8) {
      active.value = list[list.length - 1]
      return
    }
    const top = scroller.getBoundingClientRect().top
    let current = list[0]
    for (const key of list) {
      const el = node(key)
      if (el && el.getBoundingClientRect().top - top <= 150) current = key
    }
    active.value = current
  }

  function onScroll() {
    if (!frame) frame = requestAnimationFrame(measure)
  }

  function goTo(key, { instant = false } = {}) {
    const el = node(key)
    if (!el) return
    active.value = key
    revealed.add(key)
    lockedUntil = performance.now() + 900
    el.scrollIntoView({
      behavior: instant || uiStore.isMotionReduced ? 'auto' : 'smooth',
      block: 'start',
    })
  }

  /** Call again when sections are added after the first render (data arrived). */
  function observe() {
    const nodes = [...(rootEl.value?.querySelectorAll('[data-reveal]') ?? [])]
    const keyOf = (el) => el.id.slice(prefix.length)
    if (typeof IntersectionObserver === 'undefined') {
      nodes.forEach((el) => revealed.add(keyOf(el)))
      return
    }
    observer ??= new IntersectionObserver(
      (entries) => {
        entries
          .filter((entry) => entry.isIntersecting)
          .forEach((entry, order) => {
            const key = keyOf(entry.target)
            revealDelay[key] = order * 110
            revealed.add(key)
            observer.unobserve(entry.target)
          })
      },
      { root: scroller, threshold: 0.08, rootMargin: '0px 0px -5% 0px' },
    )
    nodes.filter((el) => !revealed.has(keyOf(el))).forEach((el) => observer.observe(el))
  }

  watch(active, (key) => sectionNav.setActive(key), { immediate: true })
  watch(
    () => sectionNav.request,
    (request) => {
      if (request) goTo(request.id)
    },
  )

  onMounted(() => {
    scroller = rootEl.value?.closest('.shell__page') ?? null
    scroller?.addEventListener('scroll', onScroll, { passive: true })
    observe()
  })

  onBeforeUnmount(() => {
    scroller?.removeEventListener('scroll', onScroll)
    observer?.disconnect()
    if (frame) cancelAnimationFrame(frame)
    sectionNav.setActive('')
  })

  /** Scrolls to the section named in the address (#maintenance), once it exists. */
  function followHash() {
    const fromHash = route.hash.replace(/^#/, '')
    if (keys().includes(fromHash)) requestAnimationFrame(() => goTo(fromHash, { instant: true }))
  }

  return { active, revealed, revealDelay, goTo, observe, followHash }
}
