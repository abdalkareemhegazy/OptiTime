<template>
  <!-- Which lecture a request is about, said before anything is asked. -->
  <div class="rl" :style="{ '--h': hue }">
    <span class="rl__bar" aria-hidden="true"></span>
    <div class="rl__body">
      <p class="rl__course">{{ lecture.course_name || lecture.course_code || '—' }}</p>
      <p class="rl__meta">
        <span v-if="lecture.section_name">
          <i class="bi bi-people" aria-hidden="true"></i>
          {{ lecture.section_name }}
        </span>
        <span>
          <i class="bi bi-calendar3-week" aria-hidden="true"></i>
          {{ dayLabel }}
          <!-- Isolated, or an Arabic reader is shown the end time first. -->
          <b dir="ltr">{{ lecture.start }} – {{ lecture.end }}</b>
        </span>
        <span v-if="lecture.room_name">
          <i class="bi bi-door-open" aria-hidden="true"></i>
          {{ lecture.room_name }}
        </span>
      </p>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { courseHue } from '@/features/coordinator-schedule/lib/scheduleBoard'

const props = defineProps({
  lecture: { type: Object, required: true },
  dayLabel: { type: String, default: '' },
})

const hue = computed(() =>
  courseHue(props.lecture.course_code || props.lecture.course_id || props.lecture.id || ''),
)
</script>

<style scoped>
.rl {
  position: relative;
  display: flex;
  gap: 12px;
  padding: 12px 14px;
  padding-inline-start: 18px;
  border-radius: 14px;
  background: hsl(var(--h) 92% 97%);
  border: 1px solid hsl(var(--h) 62% 86%);
  color: hsl(var(--h) 55% 24%);
}

.rl__bar {
  position: absolute;
  inset-block: 10px;
  inset-inline-start: 7px;
  width: 3px;
  border-radius: var(--ot-r-pill);
  background: hsl(var(--h) 72% 56%);
}

.rl__body {
  display: grid;
  gap: 4px;
  min-width: 0;
}

.rl__course {
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 600;
  line-height: var(--ot-lh-tight);
}

.rl__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 14px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: hsl(var(--h) 38% 34%);
}

.rl__meta span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

.rl__meta b {
  font-weight: 600;
  font-variant-numeric: tabular-nums;
}
</style>
