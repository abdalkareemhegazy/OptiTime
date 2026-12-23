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
    :icon="narrowed ? 'bi bi-search' : 'bi bi-diagram-3'"
    :text="t(`${KEY}.${narrowed ? 'searchText' : `none.${shown.side}Text`}`)"
    :title="t(`${KEY}.${narrowed ? 'searchTitle' : `none.${shown.side}`}`)"
  >
    <AppButton v-if="narrowed" icon="bi bi-x-lg" @click="clear()">
      {{ t('common.register.clearAll') }}
    </AppButton>
  </AppEmpty>

  <StructureChart v-else-if="shown.view === 'chart'" />

  <template v-else>
    <component
      :is="phone ? StructureCards : StructureTable"
      :groups="pageGroups"
      :open-key="shown.open"
      :side="shown.side"
      @open="toggle"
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
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppEmpty from '@/components/common/AppEmpty.vue'
import AppPagination from '@/components/common/AppPagination.vue'
import RegisterWait from '@/components/register/RegisterWait.vue'
import StructureChart from '@/features/organization/ui/components/chart/StructureChart.vue'
import { useStructure } from '@/features/organization/model/composables/useStructureRegister'
import StructureCards from '@/features/organization/ui/components/register/StructureCards.vue'
import StructureTable from '@/features/organization/ui/components/register/StructureTable.vue'
import { useMedia } from '@/lib/useMedia'
import { usePagedGroups } from '@/lib/usePagedGroups'

/**
 * The side shown, each branch under its head, a page at a time: a table on a
 * desk, short cards on a phone; or the whole side drawn.
 */
const KEY = 'pages.organization.empty'

const { t } = useI18n()
const { store, views, groups, shown, asked, narrowed, clear, toggle } = useStructure()
const phone = useMedia('(max-width: 720px)')

const { page, pageSize, total, from, to, setPageSize, pageGroups, turn } = usePagedGroups(
  () => groups.value,
  { storageKey: 'structure', asked, openId: () => shown.open.split(':')[1] ?? '' },
)
</script>
