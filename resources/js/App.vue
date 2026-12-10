<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import AccountActivity from './AccountActivity.vue';
import PostPanel from './PostPanel.vue';
import ProfilePanel from './ProfilePanel.vue';

const path = window.location.pathname;
const profileId = path.match(/^\/users\/(\d+)\/?$/)?.[1] ?? '';
const postId = path.match(/^\/posts\/(\d+)\/?$/)?.[1] ?? '';
const query = new URLSearchParams(window.location.search);
const mode = ref(path.startsWith('/reset-password/') ? 'reset' : 'login');
const user = ref(null);
const ready = ref(false);
const busy = ref(false);
const message = ref('');
const form = reactive({
    name: '',
    username: '',
    email: query.get('email') ?? '',
    password: '',
    password_confirmation: '',
});
const titles = {
    login: '登入',
    register: '註冊',
    forgot: '忘記密碼',
    reset: '重設密碼',
};
const needsConfirmation = computed(() => ['register', 'reset'].includes(mode.value));

async function request(endpoint, data, method = data === undefined ? 'GET' : 'POST') {
    const headers = { Accept: 'application/json' };

    if (data !== undefined) {
        const csrf = await fetch('/sanctum/csrf-cookie', { headers });
        if (!csrf.ok) throw new Error('無法建立連線，請重試。');

        const cookie = document.cookie.split('; ').find((entry) => entry.startsWith('XSRF-TOKEN='));
        if (!cookie) throw new Error('無法確認網頁工作階段，請重新整理。');

        headers['X-XSRF-TOKEN'] = decodeURIComponent(cookie.slice('XSRF-TOKEN='.length));
        if (!(data instanceof FormData)) headers['Content-Type'] = 'application/json';
    }

    const response = await fetch('/api/' + endpoint, {
        method,
        headers,
        body: data instanceof FormData ? data : JSON.stringify(data),
    });

    if (!response.ok) {
        const details = await response.json().catch(() => ({}));
        const errors = details.errors ?? {};
        const photoError = Object.keys(errors).some(field => field === 'photos' || field.startsWith('photos.'));
        const fallback = {
            401: endpoint === 'login' ? '登入失敗，請確認 Email 和密碼。' : '請重新登入後再試。',
            403: '你目前沒有權限執行這個操作。',
            404: '找不到內容，或你目前無法查看。',
            413: '上傳內容超過大小限制。',
            419: '工作階段已過期，請重新整理後重試。',
            422: '請確認輸入內容後再試。',
            429: '操作過於頻繁，請稍後再試。',
        };

        let validationMessage;
        if (response.status === 422) {
            if (photoError) validationMessage = '每篇最多 10 張照片。請選擇每張 5 MB 以內的 JPEG、PNG 或 WebP。';
            else if (errors.avatar) validationMessage = '請選擇 2 MB 以內的 JPEG、PNG 或 WebP 頭像。';
            else if (errors.password) validationMessage = '請確認密碼格式及兩次輸入是否一致。';
            else if (endpoint === 'reset-password' && !Object.keys(errors).length) validationMessage = '重設連結無效或已過期，請重新申請。';
            else validationMessage = errors.username?.[0] ?? errors.body?.[0];
        }
        throw new Error(validationMessage ?? fallback[response.status] ?? '操作失敗，請稍後再試。');
    }

    return [200, 201].includes(response.status) ? await response.json() : null;
}

onMounted(async () => {
    try {
        const response = await fetch('/api/session', { headers: { Accept: 'application/json' } });
        if (response.ok) user.value = await response.json();
        else if (response.status !== 401) throw new Error();
        ready.value = true;
    } catch {
        message.value = '無法取得登入狀態，請重新整理。';
    }
});

function changeMode(next) {
    mode.value = next;
    message.value = '';
    form.password = '';
    form.password_confirmation = '';
}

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

function submit() {
    return perform(async () => {
        const { email, name, username, password, password_confirmation } = form;

        switch (mode.value) {
            case 'register':
                await request('register', { email, name, username, password, password_confirmation });
                changeMode('login');
                message.value = '請檢查信箱，或前往登入／忘記密碼。';
                break;
            case 'login': {
                user.value = await request('login', { email, password });
                form.password = '';
                const intended = user.value.redirect && new URL(user.value.redirect, window.location.origin);
                if (intended && intended.origin === window.location.origin && intended.pathname.startsWith('/email/verify/')) {
                    window.location.assign(intended.href);
                }
                break;
            }
            case 'forgot':
                await request('forgot-password', { email });
                message.value = '若可重設密碼，系統會寄出連結，請檢查信箱。';
                break;
            case 'reset':
                await request('reset-password', {
                    email, password, password_confirmation,
                    token: decodeURIComponent(path.split('/').at(-1)),
                });
                window.history.replaceState({}, '', '/');
                changeMode('login');
                message.value = '密碼已重設，請使用新密碼登入。';
                break;
        }
    });
}

function resend() {
    return perform(async () => {
        await request('email/verification-notification', {});
        message.value = '驗證信已重寄，請檢查信箱。';
    });
}

function logout() {
    return perform(async () => {
        await request('logout', {});
        user.value = null;
        changeMode('login');
    });
}
</script>

<template>
    <main>
        <h1>Momentile</h1>
        <template v-if="profileId">
            <a href="/">首頁</a>
            <ProfilePanel :request="request" :profile-id="profileId" />
        </template>
        <template v-else-if="postId">
            <a href="/">首頁</a>
            <PostPanel :request="request" :post-id="postId" />
        </template>
        <template v-else-if="ready">
            <section v-if="user && mode !== 'reset'">
                <h2>{{ user.email_verified ? '帳號已啟用' : '等待 Email 驗證' }}</h2>
                <template v-if="!user.email_verified">
                    <p>請點擊驗證信中的連結啟用帳號。</p>
                    <button type="button" :disabled="busy" @click="resend">重寄驗證信</button>
                </template>
                <template v-else>
                    <AccountActivity :request="request" />
                    <ProfilePanel :request="request" />
                </template>
                <button type="button" :disabled="busy" @click="logout">登出</button>
            </section>
            <section v-else>
                <h2>{{ titles[mode] }}</h2>
                <form @submit.prevent="submit">
                    <label v-if="mode === 'register'">
                        顯示名稱
                        <input v-model="form.name" autocomplete="name" maxlength="80" required>
                    </label>
                    <label v-if="mode === 'register'">
                        帳號名稱（@username）
                        <input v-model.trim="form.username" autocomplete="username" pattern="[A-Za-z0-9_]{3,30}" required>
                    </label>
                    <label>
                        Email
                        <input v-model.trim="form.email" type="email" autocomplete="email" required>
                    </label>
                    <label v-if="mode !== 'forgot'">
                        密碼
                        <input v-model="form.password" type="password" :autocomplete="mode === 'login' ? 'current-password' : 'new-password'" :minlength="needsConfirmation ? 8 : undefined" required>
                    </label>
                    <label v-if="needsConfirmation">
                        確認密碼
                        <input v-model="form.password_confirmation" type="password" autocomplete="new-password" required>
                    </label>
                    <button type="submit" :disabled="busy">{{ titles[mode] }}</button>
                </form>
                <nav aria-label="帳號操作">
                    <button v-if="mode !== 'login'" type="button" :disabled="busy" @click="changeMode('login')">登入</button>
                    <button v-if="mode === 'login'" type="button" :disabled="busy" @click="changeMode('register')">註冊</button>
                    <button v-if="mode !== 'forgot'" type="button" :disabled="busy" @click="changeMode('forgot')">忘記密碼</button>
                </nav>
            </section>
        </template>
        <p v-else-if="!message" role="status">載入中…</p>
        <p v-if="message" role="status">{{ message }}</p>
    </main>
</template>

<style scoped>
main { max-width: 28rem; margin: 3rem auto; padding: 0 1rem; font-family: system-ui, sans-serif; }
form, label { display: grid; gap: 0.5rem; }
form { gap: 1rem; }
input, button { font: inherit; padding: 0.55rem; }
nav { display: flex; flex-wrap: wrap; gap: 0.5rem; margin-top: 1rem; }
</style>
