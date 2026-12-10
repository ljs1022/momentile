<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import CommentTime from './CommentTime.vue';

const props = defineProps({
    postId: { type: Number, required: true },
    request: { type: Function, required: true },
    inline: Boolean,
    canComment: Boolean,
});
const emit = defineEmits(['count']);
const likes = ref(null);
const comments = ref(null);
const threads = ref({});
const body = ref('');
const replyingTo = ref(null);
const busy = ref(false);
const message = ref('');
const now = ref(Date.now());
let clock;
const prefix = 'posts/' + props.postId;
const canInteract = computed(() => props.inline ? props.canComment : likes.value?.can_interact);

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

async function loadComments(page = 1) {
    comments.value = await props.request(prefix + '/comments?page=' + page);
    emit('count', comments.value.comments_count);
}

async function loadReplies(thread, page = 1) {
    threads.value[thread] = await props.request(prefix + '/comments/' + thread + '/replies?page=' + page);
}

onMounted(() => perform(async () => {
    clock = window.setInterval(() => { now.value = Date.now(); }, 30_000);
    if (props.inline) {
        await loadComments();
        return;
    }
    [likes.value] = await Promise.all([props.request(prefix + '/likes'), loadComments()]);
}));
onUnmounted(() => window.clearInterval(clock));

function changeLike() {
    return perform(async () => {
        likes.value = await props.request(prefix + '/like', {}, likes.value.liked ? 'DELETE' : 'PUT');
    });
}

function submit() {
    return perform(async () => {
        const comment = await props.request(prefix + '/comments', {
            body: body.value,
            reply_to_id: replyingTo.value?.id ?? null,
        });
        body.value = '';
        replyingTo.value = null;

        if (comment.thread_id) {
            await Promise.all([loadReplies(comment.thread_id), loadComments(comments.value.current_page)]);
            return;
        }

        await loadComments(comments.value?.last_page ?? 1);
        if (comments.value.current_page < comments.value.last_page) {
            await loadComments(comments.value.last_page);
        }
    });
}

function remove(comment) {
    if (!window.confirm('要刪除這則留言嗎？')) return;

    return perform(async () => {
        await props.request(prefix + '/comments/' + comment.id, {}, 'DELETE');
        if (replyingTo.value?.id === comment.id) replyingTo.value = null;
        await loadComments(comments.value.current_page);
        if (comments.value.current_page > comments.value.last_page) {
            await loadComments(comments.value.last_page);
        }
        if (comment.thread_id && comments.value.data.some(root => root.id === comment.thread_id)) {
            const page = threads.value[comment.thread_id]?.current_page ?? 1;
            await loadReplies(comment.thread_id, page);
            if (page > threads.value[comment.thread_id].last_page) {
                await loadReplies(comment.thread_id, threads.value[comment.thread_id].last_page);
            }
        }
    });
}
</script>

<template>
    <section :class="inline ? 'inline-comments' : 'surface'" aria-label="貼文互動">
        <div v-if="likes" class="button-row interaction-summary">
            <button v-if="likes.can_interact" class="heart-button" type="button" :disabled="busy" :aria-label="(likes.liked ? '取消按讚' : '按讚') + '，' + likes.count + ' 個讚'" :aria-pressed="likes.liked" @click="changeLike">
                <span class="heart-icon" aria-hidden="true">{{ likes.liked ? '♥' : '♡' }}</span>
                <span class="interaction-count" aria-hidden="true">{{ likes.count }}</span>
            </button>
            <span v-else class="interaction-count" :aria-label="likes.count + ' 個讚'"><span class="heart-icon" aria-hidden="true">♡</span> {{ likes.count }}</span>
        </div>
        <h2>留言</h2>
        <form v-if="canInteract" @submit.prevent="submit">
            <p v-if="replyingTo">
                回覆 @{{ replyingTo.author.username }}
                <button type="button" :disabled="busy" @click="replyingTo = null">取消回覆</button>
            </p>
            <label>{{ replyingTo ? '回覆內容' : '留言內容' }}
                <textarea v-model="body" :disabled="busy" maxlength="1000" rows="3" required></textarea>
            </label>
            <button class="primary-button" :disabled="busy || !body.trim()">送出</button>
        </form>
        <p v-if="message" role="status">{{ message }}</p>
        <template v-if="comments">
            <p v-if="!comments.data.length">目前沒有留言。</p>
            <ul v-else>
                <li v-for="comment in comments.data" :key="comment.id">
                    <template v-if="comment.body !== null">
                        <div class="comment-byline">
                            <a :href="'/users/' + comment.author.id">@{{ comment.author.username }}</a>
                            <CommentTime :timestamp="comment.created_at" :now="now" />
                        </div>
                        <p>{{ comment.body }}</p>
                        <button v-if="canInteract" type="button" :disabled="busy" @click="replyingTo = comment">回覆</button>
                        <button v-if="comment.can_delete" type="button" :disabled="busy" @click="remove(comment)">刪除</button>
                    </template>
                    <p v-else>此留言已刪除</p>
                    <button v-if="!threads[comment.id]" type="button" :disabled="busy" @click="perform(() => loadReplies(comment.id))">查看回覆</button>
                    <template v-else>
                        <p v-if="!threads[comment.id].data.length">目前沒有回覆。</p>
                        <ul v-else>
                            <li v-for="reply in threads[comment.id].data" :key="reply.id">
                                <div class="comment-byline">
                                    <a :href="'/users/' + reply.author.id">@{{ reply.author.username }}</a>
                                    <CommentTime :timestamp="reply.created_at" :now="now" />
                                </div>
                                <p><span v-if="reply.reply_to">回覆 @{{ reply.reply_to }}　</span>{{ reply.body }}</p>
                                <button v-if="canInteract" type="button" :disabled="busy" @click="replyingTo = reply">回覆</button>
                                <button v-if="reply.can_delete" type="button" :disabled="busy" @click="remove(reply)">刪除</button>
                            </li>
                        </ul>
                        <button v-if="threads[comment.id].prev_page_url" type="button" :disabled="busy" @click="perform(() => loadReplies(comment.id, threads[comment.id].current_page - 1))">上一頁回覆</button>
                        <button v-if="threads[comment.id].next_page_url" type="button" :disabled="busy" @click="perform(() => loadReplies(comment.id, threads[comment.id].current_page + 1))">下一頁回覆</button>
                    </template>
                </li>
            </ul>
            <button v-if="comments.prev_page_url" type="button" :disabled="busy" @click="perform(() => loadComments(comments.current_page - 1))">上一頁留言</button>
            <button v-if="comments.next_page_url" type="button" :disabled="busy" @click="perform(() => loadComments(comments.current_page + 1))">下一頁留言</button>
        </template>
    </section>
</template>

<style scoped>
textarea { display: block; width: 100%; box-sizing: border-box; }
.inline-comments { border-top: 1px solid var(--line); margin-top: 1rem; padding-top: 1rem; }
.interaction-summary { margin-bottom: 0.85rem; }
.comment-byline { display: flex; align-items: baseline; flex-wrap: wrap; gap: 0.2rem 0.6rem; }
li { margin-block: 0.8rem; }
li p { white-space: pre-wrap; overflow-wrap: anywhere; }
</style>
