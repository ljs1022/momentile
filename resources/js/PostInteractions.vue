<script setup>
import { onMounted, ref } from 'vue';

const props = defineProps({
    postId: { type: Number, required: true },
    request: { type: Function, required: true },
});
const likes = ref(null);
const comments = ref(null);
const threads = ref({});
const body = ref('');
const replyingTo = ref(null);
const busy = ref(false);
const message = ref('');
const prefix = 'posts/' + props.postId;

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
}

async function loadReplies(thread, page = 1) {
    threads.value[thread] = await props.request(prefix + '/comments/' + thread + '/replies?page=' + page);
}

onMounted(() => perform(async () => {
    [likes.value] = await Promise.all([props.request(prefix + '/likes'), loadComments()]);
}));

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
            await loadReplies(comment.thread_id);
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
    <section aria-label="貼文互動">
        <p v-if="likes">
            <button v-if="likes.can_interact" type="button" :disabled="busy" :aria-pressed="likes.liked" @click="changeLike">
                {{ likes.liked ? '取消按讚' : '按讚' }}
            </button>
            {{ likes.count }} 個讚
        </p>
        <h2>留言</h2>
        <form v-if="likes?.can_interact" @submit.prevent="submit">
            <p v-if="replyingTo">
                回覆 @{{ replyingTo.author.username }}
                <button type="button" :disabled="busy" @click="replyingTo = null">取消回覆</button>
            </p>
            <label>{{ replyingTo ? '回覆內容' : '留言內容' }}
                <textarea v-model="body" :disabled="busy" maxlength="1000" rows="3" required></textarea>
            </label>
            <button :disabled="busy || !body.trim()">送出</button>
        </form>
        <p v-if="message" role="status">{{ message }}</p>
        <template v-if="comments">
            <p v-if="!comments.data.length">目前沒有留言。</p>
            <ul v-else>
                <li v-for="comment in comments.data" :key="comment.id">
                    <template v-if="comment.body !== null">
                        <a :href="'/users/' + comment.author.id">@{{ comment.author.username }}</a>
                        <p>{{ comment.body }}</p>
                        <button v-if="likes?.can_interact" type="button" :disabled="busy" @click="replyingTo = comment">回覆</button>
                        <button v-if="comment.can_delete" type="button" :disabled="busy" @click="remove(comment)">刪除</button>
                    </template>
                    <p v-else>此留言已刪除</p>
                    <button v-if="!threads[comment.id]" type="button" :disabled="busy" @click="perform(() => loadReplies(comment.id))">查看回覆</button>
                    <template v-else>
                        <p v-if="!threads[comment.id].data.length">目前沒有回覆。</p>
                        <ul v-else>
                            <li v-for="reply in threads[comment.id].data" :key="reply.id">
                                <a :href="'/users/' + reply.author.id">@{{ reply.author.username }}</a>
                                <p><span v-if="reply.reply_to">回覆 @{{ reply.reply_to }}　</span>{{ reply.body }}</p>
                                <button v-if="likes?.can_interact" type="button" :disabled="busy" @click="replyingTo = reply">回覆</button>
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
li { margin-block: 0.8rem; }
li p { white-space: pre-wrap; overflow-wrap: anywhere; }
</style>
