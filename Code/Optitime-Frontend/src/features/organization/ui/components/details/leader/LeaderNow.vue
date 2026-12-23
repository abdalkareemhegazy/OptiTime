<template>
  <section class="ot-about">
    <div v-if="view.leader" class="ot-list">
      <PersonLine :meta="holds(view)" :person="view.leader">
        <span v-if="view.leader.lapsed || view.leader.soon" class="ot-badge is-danger is-plain">
          {{ t(`${PAGE}.reasons.one.${view.leader.lapsed ? 'lapsed' : 'endingSoon'}`) }}
        </span>
      </PersonLine>
    </div>
    <p v-else class="ot-note" :class="{ 'is-danger': view.isOpen }">
      <i class="bi bi-person-x" aria-hidden="true"></i>{{ vacant(view) }}
    </p>
    <p v-if="view.leader?.outside" class="ot-note">
      <i class="bi bi-info-circle" aria-hidden="true"></i>{{ t(`${KEY}.outside`) }}
    </p>

    <div v-if="desk.may.value && !desk.state.picking && !desk.state.removing" class="ot-presses">
      <AppButton
        :icon="view.leader ? 'bi bi-arrow-left-right' : 'bi bi-person-plus'"
        :variant="view.leader ? 'ghost' : 'primary'"
        @click="desk.startPicking()"
      >
        {{ t(`${KEY}.${view.leader ? 'change' : 'name'}.${view.kind}`) }}
      </AppButton>
      <AppButton
        v-if="view.leader"
        icon="bi bi-person-dash"
        variant="quiet"
        @click="desk.askRemove()"
      >
        {{ t(`${KEY}.remove.${view.kind}`) }}
      </AppButton>
    </div>

    <!-- Asked before the post is taken away. -->
    <p v-if="desk.state.removing" class="ot-note is-danger" role="alert">
      <span>{{ t(`${KEY}.confirmRemove.${view.kind}`, { name: view.leader?.name }) }}</span>
      <AppButton
        class="ot-note__press"
        :disabled="desk.state.busy"
        size="small"
        variant="quiet"
        @click="desk.keep()"
      >
        {{ t('common.actions.cancel') }}
      </AppButton>
      <AppButton
        :loading="desk.state.busy"
        size="small"
        variant="destroy"
        @click="desk.appoint(null)"
      >
        {{ t(`${KEY}.removeConfirm`) }}
      </AppButton>
    </p>
    <p v-if="desk.state.error && !desk.state.picking" class="ot-note is-danger" role="alert">
      <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>{{ desk.state.error }}
    </p>

    <p v-if="!desk.may.value" class="ot-about__hint">{{ t(`${KEY}.readOnly.${view.kind}`) }}</p>
  </section>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { useLeaderWords } from '@/features/organization/model/composables/useLeaderWords'
import PersonLine from '@/features/organization/ui/components/details/PersonLine.vue'

/** Who leads it now and how, or that nobody does; and changing that, or taking the post away once asked. */
const PAGE = 'pages.organization'
const KEY = `${PAGE}.details.leader`

defineProps({
  view: { type: Object, required: true },
  /** What useLeaderDesk returns. */
  desk: { type: Object, required: true },
})

const { t } = useI18n()
const { holds, vacant } = useLeaderWords()
</script>
