<script setup>
import { ref } from 'vue';

const props = defineProps({
    post: { type: Object, required: true },
    request: { type: Function, required: true },
    detail: { type: Boolean, default: false },
});
const emit = defineEmits(['updated', 'deleted']);
const image = ref(0);
const editing = ref(false);
const body = ref('');
const busy = ref(false);
const message = ref('');
let swipeStart = null;

function startSwipe(event) {
    const touch = event.touches[0];
    swipeStart = event.touches.length === 1 ? [touch.clientX, touch.clientY] : null;
}

function finishSwipe(event) {
    if (!swipeStart) return;

    const touch = event.changedTouches[0];
    const dx = touch.clientX - swipeStart[0];
    const dy = touch.clientY - swipeStart[1];
    swipeStart = null;

    if (Math.abs(dx) < 40 || Math.abs(dx) < Math.abs(dy)) return;
    image.value = Math.max(0, Math.min(props.post.photos.length - 1, image.value - Math.sign(dx)));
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

function edit() {
    body.value = props.post.body ?? '';
    editing.value = true;
}

function save() {
    return perform(async () => {
        const post = await props.request('posts/' + props.post.id, { body: body.value }, 'PATCH');
        emit('updated', post);
        editing.value = false;
    });
}

function remove() {
    if (!window.confirm('要刪除這篇貼文嗎？')) return;

    return perform(async () => {
        await props.request('posts/' + props.post.id, {}, 'DELETE');
        emit('deleted', props.post.id);
    });
}

async function copyLink() {
    try {
        await navigator.clipboard.writeText(new URL('/posts/' + props.post.id, window.location.origin).href);
        message.value = '已複製貼文連結。';
    } catch {
        message.value = '無法存取剪貼簿，可從瀏覽器網址列複製。';
    }
}
</script>

<template>
    <article>
        <header>
            <a :href="'/users/' + post.author.id">@{{ post.author.username }}</a>
            <time :datetime="post.published_at">{{ new Date(post.published_at).toLocaleString('zh-TW') }}</time>
        </header>
        <figure v-if="post.photos.length" @touchstart.passive="startSwipe" @touchend.passive="finishSwipe">
            <img :src="post.photos[image].url" :alt="'貼文照片 ' + (image + 1)">
            <figcaption v-if="post.photos.length > 1">
                <button type="button" :disabled="image === 0" @click="image--">上一張</button>
                {{ image + 1 }} / {{ post.photos.length }}
                <button type="button" :disabled="image === post.photos.length - 1" @click="image++">下一張</button>
            </figcaption>
        </figure>
        <form v-if="editing" @submit.prevent="save">
            <label>貼文文字 <textarea v-model="body" maxlength="5000" rows="4" :required="!post.photos.length"></textarea></label>
            <button :disabled="busy">儲存</button>
            <button type="button" :disabled="busy" @click="editing = false">取消</button>
        </form>
        <p v-else-if="post.body" class="body">{{ post.body }}</p>
        <p v-if="!editing && !detail"><a :href="'/posts/' + post.id">查看貼文</a></p>
        <button v-if="detail && !editing" type="button" @click="copyLink">複製貼文連結</button>
        <div v-if="post.can_edit && !editing">
            <button type="button" :disabled="busy" @click="edit">修改文字</button>
            <button type="button" :disabled="busy" @click="remove">刪除</button>
        </div>
        <p v-if="message" role="status">{{ message }}</p>
    </article>
</template>

<style scoped>
article { border-block-start: 1px solid #c9c9c9; padding: 1rem 0; }
header, figcaption { display: flex; justify-content: space-between; gap: 0.6rem; flex-wrap: wrap; }
figure { margin: 0.75rem 0; }
figure img { width: 100%; max-height: 32rem; object-fit: contain; display: block; }
.body { white-space: pre-wrap; overflow-wrap: anywhere; }
label, textarea { display: block; width: 100%; }
</style>
