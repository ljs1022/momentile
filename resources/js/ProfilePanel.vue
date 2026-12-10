<script setup>
import { onMounted, ref } from 'vue';
import FollowPanel from './FollowPanel.vue';
import PostPanel from './PostPanel.vue';

const props = defineProps({
    request: { type: Function, required: true },
    profileId: { type: String, default: '' },
    panel: { type: String, default: 'profile' },
});
const emit = defineEmits(['profile-ready', 'logout']);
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
        emit('profile-ready', Boolean(own.value.username));
    }
}

onMounted(() => perform(loadProfile));

function save() {
    return perform(async () => {
        const { username, name, bio, is_private } = draft.value;
        own.value = await props.request('profile', { username, name, bio, is_private }, 'PATCH');
        draft.value = { ...own.value };
        emit('profile-ready', Boolean(own.value.username));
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
    <div v-if="profile" class="profile-page">
        <section class="profile-summary surface">
            <div class="identity">
                <img v-if="profile.avatar_url" :src="profile.avatar_url" width="80" height="80" alt="">
                <span v-else class="avatar-placeholder" aria-hidden="true">{{ Array.from(profile.name)[0] }}</span>
                <div>
                    <h1>{{ profile.name }}</h1>
                    <p class="muted">@{{ profile.username }} · {{ profile.is_private ? '私人帳號' : '公開帳號' }}</p>
                </div>
            </div>
            <p v-if="profile.bio" class="profile-bio">{{ profile.bio }}</p>
            <p v-if="!profile.can_view_lists" class="muted">追蹤申請獲准後，就能查看貼文。</p>
            <FollowPanel :profile="profile" :request="request" @refresh="perform(loadProfile)" />
        </section>
        <PostPanel v-if="profile.can_view_lists" :request="request" :profile-id="profileId" />
    </div>
    <section v-if="own && draft" v-show="panel === 'profile'" class="surface settings-panel">
        <div class="section-heading">
            <h1>個人設定</h1>
            <a v-if="own.username" class="quiet-button" :href="'/users/' + own.id">我的個人頁</a>
        </div>
        <p v-if="!own.username">請先設定你的帳號名稱。</p>
        <form @submit.prevent="save">
            <label>帳號名稱
                <input v-model.trim="draft.username" pattern="[A-Za-z0-9_]{3,30}" required>
            </label>
            <p v-if="nextChange(own.next_username_change_at)" class="muted">下次可改名：{{ nextChange(own.next_username_change_at) }}</p>
            <label>顯示名稱 <input v-model.trim="draft.name" maxlength="80" required></label>
            <label>簡介 <textarea v-model="draft.bio" maxlength="160"></textarea></label>
            <label class="checkbox-label"><input v-model="draft.is_private" type="checkbox"> 私人帳號</label>
            <button class="primary-button" :disabled="busy">儲存</button>
        </form>
        <template v-if="own.username">
            <div class="avatar-settings">
                <img v-if="own.avatar_url" :src="own.avatar_url" width="56" height="56" alt="">
                <label>更新頭像 <input type="file" accept="image/jpeg,image/png,image/webp" :disabled="busy" @change="upload"></label>
            </div>
        </template>
        <button class="quiet-button mobile-logout" type="button" @click="$emit('logout')">登出</button>
    </section>
    <section v-if="!profileId" v-show="panel === 'search'" class="surface">
        <h1>搜尋帳號</h1>
        <form @submit.prevent="search()">
            <label>帳號名稱 <input v-model.trim="query" placeholder="輸入 @username（省略 @）" pattern="[A-Za-z0-9_]{1,30}" required></label>
            <button class="primary-button" :disabled="busy">搜尋</button>
        </form>
        <template v-if="results">
            <p v-if="!results.data.length">找不到帳號。</p>
            <ul v-else class="search-results">
                <li v-for="item in results.data" :key="item.id">
                    <a class="identity" :href="'/users/' + item.id">
                        <img v-if="item.avatar_url" :src="item.avatar_url" width="42" height="42" alt="">
                        <span v-else class="avatar-placeholder small" aria-hidden="true">{{ Array.from(item.name)[0] }}</span>
                        <span><strong>{{ item.name }}</strong><span class="search-username">@{{ item.username }}</span></span>
                    </a>
                    <p v-if="item.bio" class="muted">{{ item.bio }}</p>
                </li>
            </ul>
            <button v-if="results.prev_page_url" :disabled="busy" @click="search(results.current_page - 1)">上一頁</button>
            <button v-if="results.next_page_url" :disabled="busy" @click="search(results.current_page + 1)">下一頁</button>
        </template>
    </section>
    <p v-if="message" class="feedback" role="status">{{ message }}</p>
</template>

<style scoped>
img { object-fit: cover; border-radius: 50%; vertical-align: middle; }
.profile-page { display: grid; gap: 1.5rem; }
.profile-bio { white-space: pre-wrap; overflow-wrap: anywhere; }
.search-results { list-style: none; padding: 0; margin: 1.25rem 0; }
.search-results li { padding: 0.8rem 0; border-top: 1px solid var(--line); }
.search-results li p { margin: 0.3rem 0 0 3.4rem; overflow-wrap: anywhere; }
.search-username { display: block; font-size: 0.85rem; color: var(--muted); }
.avatar-settings { display: flex; gap: 0.8rem; align-items: center; border-top: 1px solid var(--line); margin-top: 1.3rem; padding-top: 1rem; }
.avatar-settings label { min-width: 0; }
</style>
