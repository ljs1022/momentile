<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import PostCard from './PostCard.vue';
import PostInteractions from './PostInteractions.vue';

const props = defineProps({
    request: { type: Function, required: true },
    profileId: { type: String, default: '' },
    postId: { type: String, default: '' },
    canPublish: { type: Boolean, default: false },
});
const posts = ref([]);
const cursor = ref(null);
const busy = ref(false);
const loaded = ref(false);
const message = ref('');
const body = ref('');
const photos = ref([]);
const filePicker = ref(null);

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

function load() {
    return perform(async () => {
        if (props.postId) {
            posts.value = [await props.request('posts/' + props.postId)];
        } else {
            const endpoint = props.profileId ? 'profiles/' + props.profileId + '/posts' : 'feed';
            const page = await props.request(endpoint + (cursor.value ? '?cursor=' + encodeURIComponent(cursor.value) : ''));
            posts.value.push(...page.data);
            cursor.value = page.next_cursor;
        }
        loaded.value = true;
    });
}

onMounted(load);
onUnmounted(clearPhotos);

function selectPhotos(event) {
    const picked = Array.from(event.target.files);
    event.target.value = '';
    message.value = '';

    if (photos.value.length + picked.length > 10) {
        message.value = '每篇最多可附 10 張照片。';
        return;
    }

    if (picked.some(file => !['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024)) {
        message.value = '請選擇每張 5 MB 以內的 JPEG、PNG 或 WebP 照片。';
        return;
    }

    photos.value.push(...picked.map(file => ({ file, url: URL.createObjectURL(file) })));
}

function clearPhotos() {
    for (const photo of photos.value) URL.revokeObjectURL(photo.url);
    photos.value = [];
}

function removePhoto(index) {
    URL.revokeObjectURL(photos.value[index].url);
    photos.value.splice(index, 1);
}

function move(index, offset) {
    const [photo] = photos.value.splice(index, 1);
    photos.value.splice(index + offset, 0, photo);
}

function publish() {
    return perform(async () => {
        const form = new FormData();
        form.append('body', body.value);
        for (const photo of photos.value) form.append('photos[]', photo.file);

        posts.value.unshift(await props.request('posts', form));
        clearPhotos();
        body.value = '';
        message.value = '貼文已發布。';
    });
}

function update(post) {
    posts.value = posts.value.map(item => item.id === post.id ? post : item);
}

function remove(id) {
    posts.value = posts.value.filter(item => item.id !== id);
    if (props.postId) window.location.assign('/');
}
</script>

<template>
    <section aria-label="貼文">
        <form v-if="canPublish" id="new-post" @submit.prevent="publish">
            <h2>建立貼文</h2>
            <label>文字 <textarea v-model="body" :disabled="busy" maxlength="5000" rows="4"></textarea></label>
            <button type="button" :disabled="busy || photos.length >= 10" @click="filePicker.click()">加入照片</button>
            <input ref="filePicker" type="file" multiple hidden accept="image/jpeg,image/png,image/webp" @change="selectPhotos">
            <ol v-if="photos.length">
                <li v-for="(photo, index) in photos" :key="photo.url">
                    <img :src="photo.url" :alt="'預覽照片 ' + (index + 1)">
                    <button type="button" :disabled="busy || index === 0" @click="move(index, -1)">往前</button>
                    <button type="button" :disabled="busy || index === photos.length - 1" @click="move(index, 1)">往後</button>
                    <button type="button" :disabled="busy" @click="removePhoto(index)">移除</button>
                </li>
            </ol>
            <button :disabled="busy || (!body.trim() && !photos.length)">發布</button>
        </form>
        <h2 v-if="!postId">{{ profileId ? '貼文' : '首頁動態' }}</h2>
        <p v-if="message" role="status">{{ message }}</p>
        <p v-if="loaded && !posts.length">
            目前沒有貼文。<template v-if="!profileId && !postId"><a href="#search-accounts">搜尋帳號</a>或<a v-if="canPublish" href="#new-post">建立貼文</a><span v-else>先設定帳號名稱</span>。</template>
        </p>
        <div v-if="profileId" class="grid">
            <a v-for="post in posts" :key="post.id" :href="'/posts/' + post.id" :aria-label="'開啟貼文 ' + post.id">
                <img v-if="post.photos.length" :src="post.photos[0].url" alt="">
                <span v-else>{{ post.body }}</span>
            </a>
        </div>
        <PostCard v-for="post in profileId ? [] : posts" :key="post.id" :post="post" :request="request" :detail="Boolean(postId)" @updated="update" @deleted="remove" />
        <PostInteractions v-if="postId && posts.length" :post-id="posts[0].id" :request="request" />
        <button v-if="cursor" type="button" :disabled="busy" @click="load">載入更多</button>
    </section>
</template>

<style scoped>
textarea { display: block; width: 100%; box-sizing: border-box; }
ol img { width: 4rem; height: 4rem; object-fit: cover; vertical-align: middle; }
form button { margin-block: 0.5rem; }
.grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0.35rem; }
.grid a { aspect-ratio: 1; overflow: hidden; background: #f1f1f1; color: #222; }
.grid img { width: 100%; height: 100%; display: block; object-fit: cover; }
.grid span { margin: 0.4rem; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; white-space: pre-line; }
</style>
