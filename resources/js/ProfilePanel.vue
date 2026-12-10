<script setup>
import { onMounted, ref } from 'vue';
import FollowPanel from './FollowPanel.vue';
import PostPanel from './PostPanel.vue';

const props = defineProps({
    request: { type: Function, required: true },
    profileId: { type: String, default: '' },
});
const own = ref(null);
const draft = ref(null);
const profile = ref(null);
const results = ref(null);
const query = ref('');
const busy = ref(false);
const message = ref('');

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

async function loadProfile() {
    if (props.profileId) {
        profile.value = await props.request('profiles/' + props.profileId);
    } else {
        own.value = await props.request('profile');
        draft.value = { ...own.value };
    }
}

onMounted(() => perform(loadProfile));

function save() {
    return perform(async () => {
        const { username, name, bio, is_private } = draft.value;
        own.value = await props.request('profile', { username, name, bio, is_private }, 'PATCH');
        draft.value = { ...own.value };
        message.value = '個人資料已儲存。';
    });
}

function upload(event) {
    const file = event.target.files[0];
    event.target.value = '';
    if (!file) return;

    const data = new FormData();
    data.append('avatar', file);
    return perform(async () => {
        const updated = await props.request('profile/avatar', data);
        own.value.avatar_url = updated.avatar_url + '?v=' + Date.now();
        message.value = '頭像已更新。';
    });
}

function search(page = 1) {
    return perform(async () => {
        results.value = await props.request('profiles?' + new URLSearchParams({ q: query.value, page }));
    });
}

function nextChange(date) {
    return date && new Date(date) > new Date() ? new Date(date).toLocaleString('zh-TW') : '';
}
</script>

<template>
    <section v-if="profile">
        <img v-if="profile.avatar_url" :src="profile.avatar_url" width="80" height="80" alt="">
        <h2>{{ profile.name }}</h2>
        <p>@{{ profile.username }} · {{ profile.is_private ? '私人帳號' : '公開帳號' }}</p>
        <p v-if="profile.bio">{{ profile.bio }}</p>
        <p v-if="!profile.can_view_lists">這是私人帳號。追蹤申請獲准後，就能查看貼文。</p>
        <FollowPanel :profile="profile" :request="request" @refresh="perform(loadProfile)" />
        <PostPanel v-if="profile.can_view_lists" :request="request" :profile-id="profileId" />
    </section>
    <section v-if="own && draft">
        <PostPanel v-if="own.username" :request="request" can-publish />
        <h2>個人設定</h2>
        <p v-if="!own.username">請先設定你的帳號名稱。</p>
        <form @submit.prevent="save">
            <label>帳號名稱
                <input v-model.trim="draft.username" pattern="[A-Za-z0-9_]{3,30}" required>
            </label>
            <p v-if="nextChange(own.next_username_change_at)">下次可改名：{{ nextChange(own.next_username_change_at) }}</p>
            <label>顯示名稱 <input v-model.trim="draft.name" maxlength="80" required></label>
            <label>簡介 <textarea v-model="draft.bio" maxlength="160"></textarea></label>
            <label><span><input v-model="draft.is_private" type="checkbox"> 私人帳號</span></label>
            <button :disabled="busy">儲存</button>
        </form>
        <template v-if="own.username">
            <p><a :href="'/users/' + own.id">開啟我的個人頁</a></p>
            <img v-if="own.avatar_url" :src="own.avatar_url" width="80" height="80" alt="">
            <label>更新頭像 <input type="file" accept="image/jpeg,image/png,image/webp" :disabled="busy" @change="upload"></label>
        </template>
        <h2 id="search-accounts">搜尋帳號</h2>
        <form @submit.prevent="search()">
            <label>帳號名稱 <input v-model.trim="query" pattern="[A-Za-z0-9_]{1,30}" required></label>
            <button :disabled="busy">搜尋</button>
        </form>
        <template v-if="results">
            <p v-if="!results.data.length">找不到帳號。</p>
            <ul v-else>
                <li v-for="item in results.data" :key="item.id">
                    <img v-if="item.avatar_url" :src="item.avatar_url" width="32" height="32" alt="">
                    <a :href="'/users/' + item.id">{{ item.name }} (@{{ item.username }})</a>
                    <p v-if="item.bio">{{ item.bio }}</p>
                </li>
            </ul>
            <button v-if="results.prev_page_url" :disabled="busy" @click="search(results.current_page - 1)">上一頁</button>
            <button v-if="results.next_page_url" :disabled="busy" @click="search(results.current_page + 1)">下一頁</button>
        </template>
    </section>
    <p v-if="message" role="status">{{ message }}</p>
</template>

<style scoped>
form, label { display: grid; gap: 0.5rem; }
form { gap: 0.8rem; }
img { object-fit: cover; border-radius: 50%; vertical-align: middle; }
input, textarea, button { font: inherit; }
</style>
