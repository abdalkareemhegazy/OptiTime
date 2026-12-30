import { useI18n } from 'vue-i18n'
import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'
import { dateTime } from '@/lib/formats'

/**
 * What each page of a printed document says of itself, as lib/paperPdf.js
 * takes it: the institution, when it has a name on record, what the document
 * is, when it was made, and which page of how many.
 *
 * @returns {(heading: string) => { institution: string, heading: string, generated: string, page: (n: number, of: number) => string }}
 */
export function usePaper() {
  const { t, locale } = useI18n()
  const status = useSystemStatusStore()

  return (heading) => ({
    heading,
    institution: status.institutionName(locale.value),
    generated: t('common.paper.generated', { date: dateTime(new Date()) }),
    page: (n, of) => t('common.paper.page', { n, of }),
  })
}
