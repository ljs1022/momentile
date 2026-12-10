<script setup>
import { ref } from 'vue';
import PostInteractions from './PostInteractions.vue';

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
const commentsOpen = ref(false);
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

function toggleLike() {
    return perform(async () => {
        const summary = await props.request('posts/' + props.post.id + '/like', {}, props.post.liked ? 'DELETE' : 'PUT');
        emit('updated', { ...props.post, liked: summary.liked, likes_count: summary.count });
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
    <article class="post-card">
        <header>
            <a class="identity" :href="'/users/' + post.author.id">
                <img v-if="post.author.avatar_url" class="small" :src="post.author.avatar_url" width="42" height="42" alt="">
                <span v-else class="avatar-placeholder small" aria-hidden="true">{{ Array.from(post.author.name)[0] }}</span>
                <span><strong>{{ post.author.name }}</strong><span class="post-username">@{{ post.author.username }}</span></span>
            </a>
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
        <div class="post-content">
            <form v-if="editing" @submit.prevent="save">
                <label>貼文文字 <textarea v-model="body" maxlength="5000" rows="4" :required="!post.photos.length"></textarea></label>
                <div class="button-row">
                    <button class="primary-button" :disabled="busy">儲存</button>
                    <button type="button" :disabled="busy" @click="editing = false">取消</button>
                </div>
            </form>
            <p v-else-if="post.body" class="body">{{ post.body }}</p>
            <div v-if="!editing" class="button-row">
                <button
                    v-if="!detail && post.can_like"
                    class="heart-button"
                    type="button"
                    :aria-label="(post.liked ? '取消按讚' : '按讚') + '，' + post.likes_count + ' 個讚'"
                    :aria-pressed="post.liked"
                    :disabled="busy"
                    @click="toggleLike"
                >
                    <span class="heart-icon" aria-hidden="true">{{ post.liked ? '♥' : '♡' }}</span>
                    <span class="interaction-count" aria-hidden="true">{{ post.likes_count }}</span>
                </button>
                <span v-else-if="!detail && post.likes_count !== undefined" class="interaction-count" :aria-label="post.likes_count + ' 個讚'">
                    <span class="heart-icon" aria-hidden="true">♡</span> {{ post.likes_count }}
                </span>
                <button
                    v-if="!detail"
                    class="comment-button"
                    type="button"
                    :aria-label="(commentsOpen ? '收起留言' : '展開留言') + '，' + post.comments_count + ' 則'"
                    :aria-expanded="commentsOpen"
                    @click="commentsOpen = !commentsOpen"
                >
                    <span class="comment-icon" aria-hidden="true"></span>
                    <span aria-hidden="true">{{ post.comments_count }}</span>
                </button>
                <button v-if="detail" class="icon-button" type="button" aria-label="複製貼文連結" title="複製貼文連結" @click="copyLink">
                    <span class="post-action-icon link-icon" aria-hidden="true"></span>
                </button>
                <a v-else class="quiet-button icon-button" :href="'/posts/' + post.id" aria-label="查看貼文" title="查看貼文">
                    <span class="post-action-icon view-icon" aria-hidden="true"></span>
                </a>
                <template v-if="post.can_edit">
                    <button class="icon-button" type="button" aria-label="修改文字" title="修改文字" :disabled="busy" @click="edit">
                        <span class="post-action-icon edit-icon" aria-hidden="true"></span>
                    </button>
                    <button class="icon-button" type="button" aria-label="刪除貼文" title="刪除貼文" :disabled="busy" @click="remove">
                        <span class="post-action-icon trash-icon" aria-hidden="true"></span>
                    </button>
                </template>
            </div>
            <PostInteractions
                v-if="commentsOpen"
                :post-id="post.id"
                :request="request"
                :can-comment="post.can_like"
                inline
                @count="emit('updated', { id: post.id, comments_count: $event })"
            />
            <p v-if="message" class="feedback" role="status">{{ message }}</p>
        </div>
    </article>
</template>

<style scoped>
header, figcaption { display: flex; align-items: center; justify-content: space-between; gap: 0.65rem; flex-wrap: wrap; padding: 0.9rem 1.1rem; }
header time, .post-username { font-size: 0.8rem; color: var(--muted); }
.post-username { display: block; }
figure { margin: 0; background: #eee9e5; }
figure img { width: 100%; max-height: 42rem; object-fit: contain; display: block; }
figcaption { color: var(--muted); background: var(--card); padding-bottom: 0; }
.post-content { padding: 0.85rem 1.1rem 1.1rem; }
.post-content p { margin-top: 0; }
.body { white-space: pre-wrap; overflow-wrap: anywhere; }
.icon-button { display: inline-grid; place-items: center; width: 2.75rem; min-height: 2.75rem; padding: 0.4rem; }
.post-action-icon { display: block; position: relative; width: 1.15rem; height: 1.15rem; }
.post-action-icon::before, .post-action-icon::after { content: ""; position: absolute; }
.view-icon::before { inset: 15%; border: 1.5px solid currentColor; border-radius: 70% 12% 70% 12%; transform: rotate(45deg); }
.view-icon::after { inset: 36%; border: 1.5px solid currentColor; border-radius: 50%; }
.edit-icon { transform: rotate(44deg); }
.edit-icon::before { inset: 5% 35% 33%; border: 1.5px solid currentColor; border-radius: 2px 2px 0 0; }
.edit-icon::after { top: 67%; left: 35%; width: 30%; height: 29%; background: currentColor; clip-path: polygon(0 0, 100% 0, 50% 100%); }
.trash-icon::before { inset: 28% 22% 5%; border: 1.5px solid currentColor; border-top: 0; border-radius: 0 0 2px 2px; }
.trash-icon::after { left: 12%; right: 12%; top: 24%; height: 1.5px; border-radius: 1px; background: currentColor; box-shadow: 0 -4px 0 -0.4px currentColor; }
.link-icon { transform: rotate(-45deg); }
.link-icon::before, .link-icon::after { width: 54%; height: 43%; top: 28%; border: 1.5px solid currentColor; border-radius: 0.4rem; }
.link-icon::before { left: 0; }
.link-icon::after { right: 0; }
</style>
