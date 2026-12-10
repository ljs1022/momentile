<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
    timestamp: { type: String, required: true },
    now: { type: Number, required: true },
});
const expanded = ref(false);
const date = computed(() => new Date(props.timestamp));
const relative = new Intl.RelativeTimeFormat('zh-TW', { numeric: 'always' });
const full = new Intl.DateTimeFormat('zh-TW', {
    year: 'numeric', month: 'long', day: 'numeric',
    hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
});
const short = new Intl.DateTimeFormat('zh-TW', { month: 'long', day: 'numeric' });
const withYear = new Intl.DateTimeFormat('zh-TW', { year: 'numeric', month: 'long', day: 'numeric' });
const absolute = computed(() => full.format(date.value));
const compact = computed(() => {
    const minutes = Math.max(0, Math.floor((props.now - date.value.getTime()) / 60_000));

    if (minutes < 1) return '剛剛';
    if (minutes < 60) return relative.format(-minutes, 'minute');
    if (minutes < 1440) return relative.format(-Math.floor(minutes / 60), 'hour');
    if (minutes < 7 * 1440) return relative.format(-Math.floor(minutes / 1440), 'day');

    const formatter = date.value.getFullYear() === new Date(props.now).getFullYear() ? short : withYear;
    return formatter.format(date.value);
});
</script>

<template>
    <time :datetime="timestamp">
        <button
            class="comment-time"
            type="button"
            :aria-label="(expanded ? '收起留言時間，' : '顯示完整留言時間，') + absolute"
            :aria-expanded="expanded"
            @click="expanded = !expanded"
        >{{ expanded ? absolute : compact }}</button>
    </time>
</template>

<style scoped>
.comment-time { min-height: 2rem; padding: 0.15rem 0.25rem; border: 0; background: transparent; color: var(--muted); font-size: 0.8rem; font-weight: 400; text-align: start; }
</style>
