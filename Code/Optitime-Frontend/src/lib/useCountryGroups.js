import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { countryOptions, NEAR_COUNTRIES } from '@/lib/countries'

/**
 * The countries as GroupedOptions lists them in a select: the near ones
 * first, then all of them by their name in the reader's language.
 */
export function useCountryGroups() {
  const { t, locale } = useI18n()
  return computed(() => {
    const { first, rest } = countryOptions(locale.value, NEAR_COUNTRIES)
    const options = (list) => list.map(({ code, name }) => ({ value: code, label: name }))
    return [
      { label: t('common.countries.near'), options: options(first) },
      { label: t('common.countries.all'), options: options(rest) },
    ]
  })
}
