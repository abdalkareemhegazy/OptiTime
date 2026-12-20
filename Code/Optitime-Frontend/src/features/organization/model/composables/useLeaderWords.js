import { useI18n } from 'vue-i18n'
import { fromYmd } from '@/lib/clock'
import { longDate } from '@/lib/formats'

const KEY = 'pages.organization.leader'

/** How a faculty's, department's or office's leader holds the post, in words; and a post nobody holds. */
export function useLeaderWords() {
  const { t } = useI18n()

  /** The post itself, acting until a date, or named but no longer holding it. */
  function holds(view) {
    const { lapsed, acting, endsAt } = view.leader
    if (lapsed) return t(`${KEY}.lapsed.${view.kind}`)
    if (acting) return t(`${KEY}.actingUntil`, { date: longDate(fromYmd(endsAt)) })
    return t(`${KEY}.post.${view.kind}`)
  }

  return {
    holds,
    vacant: (view) => t(`${KEY}.vacant.${view.kind}`),
    /** One line: who, and how; or that nobody does. */
    line: (view) =>
      view.leader ? `${view.leader.name} · ${holds(view)}` : t(`${KEY}.vacant.${view.kind}`),
  }
}
