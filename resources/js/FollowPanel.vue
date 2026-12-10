<script setup>
import { ref } from 'vue';

const props = defineProps({
    profile: { type: Object, required: true },
    request: { type: Function, required: true },
});
const emit = defineEmits(['refresh']);
const list = ref(null);
const kind = ref('followers');
const busy = ref(false);
const message = ref('');
const buttons = { pending: '撤回申請', accepted: '取消追蹤' };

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

async function getList(page) {
    list.value = await props.request('profiles/' + props.profile.id + '/' + kind.value + '?page=' + page);
}

function openList(next, page = 1) {
    return perform(async () => {
        kind.value = next;
        list.value = null;
        await getList(page);
    });
}

function toggleFollow() {
    return perform(async () => {
        await props.request('profiles/' + props.profile.id + '/follow', {}, props.profile.follow_status ? 'DELETE' : 'POST');
        list.value = null;
        emit('refresh');
    });
}

function removeFollower(id) {
    return perform(async () => {
        await props.request('followers/' + id, {}, 'DELETE');
        await getList(1);
    });
}
</script>

<template>
    <button v-if="profile.can_follow" type="button" :disabled="busy" @click="toggleFollow">
        {{ buttons[profile.follow_status] ?? (profile.is_private ? '申請追蹤' : '追蹤') }}
    </button>
    <div v-if="profile.can_view_lists">
        <button type="button" :disabled="busy" @click="openList('followers')">追蹤者</button>
        <button type="button" :disabled="busy" @click="openList('following')">追蹤中</button>
        <template v-if="list">
            <h3>{{ kind === 'followers' ? '追蹤者' : '追蹤中' }}</h3>
            <p v-if="!list.data.length">名單目前是空的。</p>
            <ul v-else>
                <li v-for="member in list.data" :key="member.id">
                    <a :href="'/users/' + member.id">{{ member.name }} (@{{ member.username }})</a>
                    <button v-if="profile.can_manage_followers && kind === 'followers'" type="button" :disabled="busy" @click="removeFollower(member.id)">
                        移除追蹤者
                    </button>
                </li>
            </ul>
            <button v-if="list.prev_page_url" type="button" :disabled="busy" @click="openList(kind, list.current_page - 1)">上一頁</button>
            <button v-if="list.next_page_url" type="button" :disabled="busy" @click="openList(kind, list.current_page + 1)">下一頁</button>
        </template>
    </div>
    <p v-if="message" role="status">{{ message }}</p>
</template>
