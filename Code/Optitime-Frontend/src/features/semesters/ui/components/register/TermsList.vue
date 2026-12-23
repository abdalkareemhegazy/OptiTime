<template>
  <RegisterWait v-if="!store.initialized" :rows="6" />

  <AppEmpty
    v-else-if="store.loadError && !views.length"
    error
    icon="bi bi-wifi-off"
    :text="t(`${KEY}.errorText`)"
    :title="t(`${KEY}.errorTitle`)"
  >
    <AppButton icon="bi bi-arrow-clockwise" :loading="store.loading" @click="store.refresh()">
      {{ t(`${KEY}.retry`) }}
    </AppButton>
  </AppEmpty>

  <AppEmpty
    v-else-if="!groups.length"
    :icon="narrowed ? 'bi bi-search' : 'bi bi-calendar3'"
    :text="narrowed ? t(`${KEY}.searchText`) : noneText"
    :title="t(narrowed ? `${KEY}.searchTitle` : `${HEAD}.none`)"
  >
    <AppButton v-if="narrowed" icon="bi bi-x-lg" @click="clear()">
      {{ t('common.register.clearAll') }}
    </AppButton>
    <AppButton
      v-else-if="can.createYear.value"
      icon="bi bi-calendar-plus"
      variant="primary"
      @click="emit('year')"
    >
      {{ t('pages.semestersManagement.newYear') }}
    </AppButton>
  </AppEmpty>

  <template v-else>
    <component
      :is="phone ? TermsCards : TermsTable"
      :groups="pageGroups"
      :open-id="shown.open"
      :year-id="shown.year"
      @create="emit('create', $event)"
      @open="openTerm"
      @year="showYear"
      @holidays="showYear($event, 'holidays')"
    />
    <AppPagination
      class="ot-register__pages"
      :from="from"
      :page="page"
      :page-size="pageSize"
      :to="to"
      :total="total"
      @update:page="turn"
      @update:page-size="setPageSize"
    />
  </template>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppEmpty from '@/components/common/AppEmpty.vue'
import AppPagination from '@/components/common/AppPagination.vue'
import RegisterWait from '@/components/register/RegisterWait.vue'
import { useTerms } from '@/features/semesters/model/composables/useTermRegister'
import TermsCards from '@/features/semesters/ui/components/register/TermsCards.vue'
import TermsTable from '@/features/semesters/ui/components/register/TermsTable.vue'
import { useMedia } from '@/lib/useMedia'
import { usePagedGroups } from '@/lib/usePagedGroups'

/** The terms under their years, a page at a time: a table on a desk, short cards on a phone, and what to say with none to show. */
const KEY = 'pages.semestersManagement.empty'
const HEAD = 'pages.semestersManagement.head'

const emit = defineEmits(['create', 'year'])
const { t } = useI18n()
const { store, can, views, groups, shown, asked, narrowed, clear, openTerm, showYear } = useTerms()

/** With no year yet: how to begin, to whoever may add one; when years show, to everyone else. */
const noneText = computed(() => t(can.createYear.value ? `${HEAD}.noneText` : `${HEAD}.noneLater`))
const phone = useMedia('(max-width: 720px)')

const { page, pageSize, total, from, to, pageGroups, turn, setPageSize } = usePagedGroups(
  () => groups.value,
  { storageKey: 'terms', asked, openId: () => shown.open },
)
</script>
