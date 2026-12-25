<template>
  <RegisterWait v-if="!store.initialized" :rows="6" />

  <AppEmpty
    v-else-if="store.loadError && !programs.length"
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
    :icon="narrowed ? 'bi bi-search' : 'bi bi-journals'"
    :text="t(`${KEY}.${narrowed ? 'searchText' : 'noneText'}`)"
    :title="t(`${KEY}.${narrowed ? 'searchTitle' : 'noneTitle'}`)"
  >
    <AppButton v-if="narrowed" icon="bi bi-x-lg" @click="clear()">
      {{ t('common.register.clearAll') }}
    </AppButton>
  </AppEmpty>

  <template v-else>
    <component
      :is="phone ? PlansCards : PlansTable"
      :can-create="can.create.value"
      :groups="pageGroups"
      @create="emit('create', $event)"
      @open="open"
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
import { useRouter } from 'vue-router'
import AppButton from '@/components/common/AppButton.vue'
import AppEmpty from '@/components/common/AppEmpty.vue'
import AppPagination from '@/components/common/AppPagination.vue'
import RegisterWait from '@/components/register/RegisterWait.vue'
import { usePlans } from '@/features/plans/model/composables/usePlansRegister'
import PlansCards from '@/features/plans/ui/components/register/PlansCards.vue'
import PlansTable from '@/features/plans/ui/components/register/PlansTable.vue'
import { useMedia } from '@/lib/useMedia'
import { usePagedGroups } from '@/lib/usePagedGroups'

/** The plans under their programmes, a page at a time: a table on a desk, short cards on a phone, and what to say with none to show. */
const KEY = 'pages.plans.empty'

const emit = defineEmits(['create'])
const { t } = useI18n()
const router = useRouter()
const { store, can, programs, groups, asked, narrowed, clear } = usePlans()
const phone = useMedia('(max-width: 720px)')

// A programme with no plan yet keeps its heading, with the press for its first.
const { page, pageSize, total, from, to, setPageSize, pageGroups, turn } = usePagedGroups(
  () => groups.value,
  { storageKey: 'plans', asked, keyOf: (group) => group.program.id },
)

const open = (id) => router.push({ name: 'study-plan', params: { id } })
</script>
