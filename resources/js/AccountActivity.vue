<script setup>
import { onMounted, ref, watch } from 'vue';

const props = defineProps({ request: { type: Function, required: true }, active: Boolean });
const emit = defineEmits(['unread']);
const notifications = ref(null);
const selected = ref('notifications');
const requests = ref(null);
const busy = ref(false);
const message = ref('');
const descriptions = {
    followed: '開始追蹤你。',
    follow_requested: '申請追蹤你。',
    follow_accepted: '已核准你的追蹤申請。',
    follow_activated: '已將帳號設為公開，你的追蹤已生效。',
    post_liked: '對你的貼文按了讚。',
    post_commented: '在你的貼文留言。',
    comment_replied: '回覆了你的留言。',
};

async function perform(action) {
    busy.value = true;
    message.value = '';
    try {
        await action();
    } catch (error) {
        message.value = error.message;
    } finally {
        busy.value = false;
    }
}

async function loadNotifications(page = 1) {
    notifications.value = await props.request('notifications?page=' + page);
    emit('unread', notifications.value.unread_count);
}

async function loadRequests(page = 1) {
    requests.value = await props.request('follow-requests?page=' + page);
}

onMounted(() => perform(() => loadNotifications()));
watch(() => props.active, active => {
    if (active && !busy.value) open(selected.value);
});

function open(next, page = 1) {
    return perform(async () => {
        selected.value = next;
        if (next === 'notifications') await loadNotifications(page);
        else await loadRequests(page);
    });
}

function resolveRequest(id, approve) {
    return perform(async () => {
        const path = 'follow-requests/' + id;
        await props.request(approve ? path + '/approve' : path, {}, approve ? 'POST' : 'DELETE');
        await loadRequests();
    });
}

function read(notification) {
    return perform(async () => {
        if (!notification.read_at) {
            await props.request('notifications/' + notification.id + '/read', {}, 'PATCH');
        }
        if (notification.data.event === 'follow_requested') {
            selected.value = 'requests';
            await Promise.all([loadRequests(), loadNotifications()]);
            return;
        }
        window.location.assign(notification.data.post_id ? '/posts/' + notification.data.post_id : '/users/' + notification.data.actor_id);
    });
}

function readAll() {
    return perform(async () => {
        await props.request('notifications/read-all', {}, 'PATCH');
        await loadNotifications();
    });
}
</script>

<template>
    <div class="surface activity-panel">
        <h1>通知</h1>
        <nav class="subnav" aria-label="通知類別">
            <button type="button" :aria-pressed="selected === 'notifications'" :disabled="busy" @click="open('notifications')">全部通知</button>
            <button type="button" :aria-pressed="selected === 'requests'" :disabled="busy" @click="open('requests')">追蹤申請</button>
        </nav>
        <section v-if="selected === 'requests' && requests">
            <p v-if="!requests.data.length">目前沒有待審核的申請。</p>
            <ul v-else>
                <li v-for="member in requests.data" :key="member.id">
                    <a :href="'/users/' + member.id">{{ member.name }} (@{{ member.username }})</a>
                    <button type="button" :disabled="busy" @click="resolveRequest(member.id, true)">核准</button>
                    <button type="button" :disabled="busy" @click="resolveRequest(member.id, false)">拒絕</button>
                </li>
            </ul>
            <button v-if="requests.prev_page_url" type="button" :disabled="busy" @click="open('requests', requests.current_page - 1)">上一頁</button>
            <button v-if="requests.next_page_url" type="button" :disabled="busy" @click="open('requests', requests.current_page + 1)">下一頁</button>
        </section>
        <section v-if="selected === 'notifications' && notifications">
            <button type="button" :disabled="busy || !notifications.unread_count" @click="readAll">全部標為已讀</button>
            <p v-if="!notifications.notifications.data.length">目前沒有通知。</p>
            <ul v-else>
                <li v-for="item in notifications.notifications.data" :key="item.id">
                    <button type="button" :disabled="busy" @click="read(item)">
                        <strong v-if="!item.read_at">未讀</strong>
                        {{ item.data.actor_name }}{{ descriptions[item.data.event] }}
                    </button>
                </li>
            </ul>
            <button v-if="notifications.notifications.prev_page_url" type="button" :disabled="busy" @click="open('notifications', notifications.notifications.current_page - 1)">上一頁</button>
            <button v-if="notifications.notifications.next_page_url" type="button" :disabled="busy" @click="open('notifications', notifications.notifications.current_page + 1)">下一頁</button>
        </section>
        <p v-if="message" class="feedback" role="status">{{ message }}</p>
    </div>
</template>
