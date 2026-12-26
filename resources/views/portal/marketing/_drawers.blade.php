{{-- Marketing: ngăn kéo / hộp thoại dùng chung — soạn & sửa bài, chọn media, chiến dịch (xem / tạo), link (tạo / thống kê), hộp thư, xác nhận --}}
@php use App\Support\Marketing\MarketingUi; $products ??= null; @endphp

{{-- ===== Ngăn soạn / sửa bài ===== --}}
{{-- z 52: mở bài từ ngăn chiến dịch thì nằm trên ngăn đó, dưới hộp chọn media (55). setTimeout: Esc chỉ đóng ngăn bài, ngăn chiến dịch còn mở --}}
<div x-show="ed" x-cloak style="z-index:52" class="fixed inset-0 z-50 flex justify-end" @keydown.escape.window="if (ed && !picker && !confirmBox) setTimeout(() => ed = null)">
    <div class="absolute inset-0 bg-black/40" @click="ed = null" x-show="ed" x-transition.opacity></div>
    <div class="relative w-full max-w-[1040px] h-full bg-white shadow-2xl flex flex-col" x-show="ed" x-transition:enter="transition duration-200" x-transition:enter-start="translate-x-8 opacity-0">
        <template x-if="ed">
        <div class="flex flex-col h-full min-h-0">
            {{-- đầu ngăn --}}
            <div class="px-5 py-3 border-b border-line flex items-center gap-3">
                <div class="min-w-0 flex-1">
                    <p class="text-[12px] text-muted" x-text="ed.id ? ('Bài #' + ed.id + (ed.archived ? ' · đã lưu trữ' : '')) : 'Bài mới'"></p>
                    <p class="font-semibold text-[16px] truncate" x-text="ed.title || 'Soạn bài'"></p>
                </div>
                <template x-if="ed.lifecycle"><span :class="tag('lifecycle', ed.lifecycle.state)[1]" x-text="tag('lifecycle', ed.lifecycle.state)[0]"></span></template>
                <button type="button" class="p-btn-ghost p-btn-sm !px-1.5" @click="ed = null"><x-portal.icon name="x" class="w-5 h-5"/></button>
            </div>
            <div x-show="ed.loading" class="p-6 space-y-3"><div class="p-skel h-6 w-1/2"></div><div class="p-skel h-40"></div><div class="p-skel h-24"></div></div>

            <div x-show="!ed.loading" class="flex-1 min-h-0 grid lg:grid-cols-[1fr_340px]">
                {{-- cột soạn --}}
                <div class="overflow-y-auto p-5 space-y-4 text-[13px]">
                    <template x-if="!ed.id">
                        <div class="flex flex-wrap items-center gap-2">
                            <div class="inline-flex rounded-xl bg-black/[.04] p-0.5"><button type="button" class="px-3 h-8 rounded-[10px]" :class="ed.type === 'post' ? 'bg-white shadow-btn font-semibold' : 'text-muted'" @click="ed.type = 'post'">Bài đăng</button><button type="button" class="px-3 h-8 rounded-[10px]" :class="ed.type === 'task' ? 'bg-white shadow-btn font-semibold' : 'text-muted'" @click="ed.type = 'task'">Việc cần làm</button></div>
                            <select x-model="ed.product" @change="fromProduct()" class="p-input h-8 max-w-[300px] ml-auto" x-show="ed.type === 'post'"><option value="">Lấy nội dung từ sản phẩm…</option>@foreach(\App\Models\Product::storefront()->latest('id')->limit(150)->get(['id', 'code', 'name']) as $p)<option value="{{ $p->id }}">{{ $p->code }} · {{ \Illuminate\Support\Str::limit($p->name, 50) }}</option>@endforeach</select>
                        </div>
                    </template>
                    <label class="grid gap-1"><span class="p-label">Tiêu đề <span class="text-muted font-normal">(nội bộ, không đăng)</span></span><input x-model="ed.title" maxlength="191" class="p-input h-10 text-[14px]" placeholder="VD: TikTok — 3 cách phối túi đi tiệc"></label>

                    <template x-if="ed.type === 'post'"><div class="space-y-4">
                        <div>
                            <span class="p-label" x-text="ed.id ? 'Kênh' : 'Đăng lên kênh (mỗi kênh tạo 1 bài để chỉnh riêng)'"></span>
                            <div class="flex flex-wrap gap-1.5 mt-1">
                                <template x-for="p in L.postPlatforms" :key="p">
                                    <button type="button" class="inline-flex items-center gap-1.5 h-8 pl-1 pr-3 rounded-full border text-[12.5px] transition"
                                            :class="(ed.id ? ed.platform === p : ed.platforms.includes(p)) ? 'border-brand bg-[#EFF8FF] font-semibold' : 'border-line hover:border-brand'"
                                            @click="ed.id ? (ed.platform = p, loadGolden()) : togglePlatform(p)">
                                        <span class="inline-grid place-items-center w-6 h-6 rounded-full text-white text-[10px] font-bold" :style="plat(p).icon ? 'background:url(' + plat(p).icon + ') center/cover;border-radius:22%' : 'background:' + plat(p).color" x-text="plat(p).icon ? '' : plat(p).short"></span><span x-text="plat(p).label"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                        <div>
                            <div class="flex items-center mb-1"><span class="p-label flex-1">Nội dung</span>
                                <span class="text-[11.5px] tabular-nums" :class="limit() && ed.text.length > limit() ? 'text-danger font-semibold' : 'text-muted'" x-text="ed.text.length.toLocaleString('vi') + (limit() ? ' / ' + limit().toLocaleString('vi') : '') + ' ký tự'"></span></div>
                            <textarea x-model="ed.text" rows="9" class="p-input h-auto py-2.5 leading-relaxed w-full" placeholder="Viết nội dung bài… (xuống dòng, emoji đều được)"></textarea>
                        </div>
                        <div class="grid md:grid-cols-2 gap-3">
                            <label class="grid gap-1"><span class="p-label">Hashtag</span><input x-model="ed.hashtags" class="p-input h-9" placeholder="#tenhang #tuixach"></label>
                            <label class="grid gap-1"><span class="p-label">Kêu gọi hành động</span><input x-model="ed.cta" maxlength="200" class="p-input h-9" placeholder="VD: Nhắn inbox để được tư vấn"></label>
                        </div>
                        {{-- media --}}
                        <div>
                            <div class="flex items-center mb-1.5"><span class="p-label flex-1">Ảnh / video <span class="text-muted font-normal" x-text="'(' + ed.media.length + '/20)'"></span></span>
                                <button type="button" class="p-btn-default p-btn-sm" @click="openPicker()"><x-portal.icon name="image" class="w-4 h-4"/>Thêm media</button></div>
                            <div class="flex flex-wrap gap-2" x-show="ed.media.length">
                                <template x-for="(m, i) in ed.media" :key="m.id">
                                    <div class="relative w-24 h-24 rounded-xl overflow-hidden bg-black/[.05] group/m border border-line">
                                        <template x-if="m.kind === 'video'"><video :src="m.url" class="w-full h-full object-cover" muted></video></template>
                                        <template x-if="m.kind !== 'video'"><img :src="m.url" class="w-full h-full object-cover cursor-zoom-in" @click="viewMedia(ed.media, i)" alt=""></template>
                                        <span x-show="m.kind === 'video'" class="absolute left-1 bottom-1 p-tag-gray !h-5 !text-[10px]">Video</span>
                                        <button type="button" class="absolute top-1 right-1 w-6 h-6 grid place-items-center rounded-full bg-black/60 text-white opacity-0 group-hover/m:opacity-100" @click="ed.media.splice(i, 1)" title="Bỏ"><x-portal.icon name="x" class="w-3.5 h-3.5"/></button>
                                    </div>
                                </template>
                            </div>
                            <label x-show="!ed.media.length" class="p-dropzone flex flex-col items-center justify-center gap-1 h-24 rounded-xl border-2 border-dashed border-line text-muted cursor-pointer hover:border-brand"
                                   @dragover.prevent @drop.prevent="upload($event.dataTransfer.files)">
                                <x-portal.icon name="upload" class="w-5 h-5"/><span class="text-[12.5px]">Kéo thả ảnh / video vào đây hoặc bấm để chọn — hoặc <button type="button" class="text-brand" @click.prevent="openPicker()">chọn từ thư viện</button></span>
                                <input type="file" multiple accept="image/*,video/mp4,video/quicktime" class="hidden" @change="upload($event.target.files)">
                            </label>
                        </div>
                    </div></template>
                    <template x-if="ed.type === 'task'"><label class="grid gap-1"><span class="p-label">Mô tả việc</span><textarea x-model="ed.notes" rows="6" class="p-input h-auto py-2"></textarea></label></template>

                    {{-- xem trước --}}
                    <template x-if="ed.type === 'post' && (ed.text || ed.media.length)">
                        <div>
                            <span class="p-label">Xem trước</span>
                            <div class="mt-1.5 max-w-[420px] rounded-2xl border border-line overflow-hidden bg-white">
                                <div class="flex items-center gap-2 px-3 py-2.5"><span class="inline-grid place-items-center w-8 h-8 rounded-full text-white text-[11px] font-bold" :style="plat(ed.platform || ed.platforms[0]).icon ? 'background:url(' + plat(ed.platform || ed.platforms[0]).icon + ') center/cover;border-radius:22%' : 'background:' + plat(ed.platform || ed.platforms[0]).color" x-text="plat(ed.platform || ed.platforms[0]).icon ? '' : plat(ed.platform || ed.platforms[0]).short"></span>
                                    <div><p class="text-[13px] font-semibold" x-text="(cfg.accounts.find((a) => a.platform === (ed.platform || ed.platforms[0])) || {}).name || 'Trang của bạn'"></p><p class="text-[11px] text-muted" x-text="ed.due_date ? (ed.due_time + ' · ' + ed.due_date.split('-').reverse().join('/')) : 'Chưa hẹn giờ'"></p></div></div>
                                <p class="px-3 pb-2 text-[13px] whitespace-pre-line leading-relaxed" x-text="ed.text"></p>
                                <p class="px-3 pb-2 text-[13px] text-brand" x-show="ed.hashtags" x-text="ed.hashtags"></p>
                                <template x-if="ed.media.length"><div class="grid gap-0.5" :class="ed.media.length > 1 ? 'grid-cols-2' : ''"><template x-for="m in ed.media.slice(0, 4)" :key="m.id"><img :src="m.url" class="w-full aspect-square object-cover bg-black/[.05]" alt=""></template></div></template>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- cột bên: lịch, phụ trách, thao tác, trao đổi --}}
                <div class="border-l border-line bg-black/[.015] overflow-y-auto p-4 space-y-4 text-[13px]">
                    <div class="space-y-2">
                        <p class="p-label">Hạn đăng</p>
                        <div class="grid grid-cols-[1fr_110px] gap-2"><input type="date" x-model="ed.due_date" @change="loadGolden()" class="p-input h-9"><input type="time" x-model="ed.due_time" class="p-input h-9"></div>
                        <div x-show="golden.length" class="flex flex-wrap items-center gap-1.5"><span class="text-[11.5px] text-muted">Giờ vàng:</span>
                            <template x-for="t in golden" :key="t"><button type="button" class="p-chip !h-6 !px-2 !text-[11.5px]" :class="ed.due_time === t ? 'font-bold' : ''" @click="ed.due_time = t" x-text="t"></button></template></div>
                    </div>
                    <template x-if="!ed.id">
                        <div class="space-y-2">
                            <label class="grid gap-1" x-show="cfg.projects.length > 1"><span class="p-label">Thương hiệu</span><select x-model="ed.project_id" class="p-input h-9"><template x-for="p in cfg.projects" :key="p.id"><option :value="p.id" x-text="p.name" :selected="p.id === ed.project_id"></option></template></select></label>
                            <label class="grid gap-1"><span class="p-label">Thuộc chiến dịch</span><select x-model="ed.plan_id" class="p-input h-9"><option value="">— Bài lẻ —</option><template x-for="c in cfg.campaigns.filter((c) => !c.archived)" :key="c.id"><option :value="c.id" x-text="c.name"></option></template></select></label>
                        </div>
                    </template>
                    <template x-if="ed.id">
                        <div class="space-y-4">
                            <div>
                                <p class="p-label mb-1">Phụ trách</p>
                                <select class="p-input h-9 w-full" @focus="loadAssignees()" @change="assign($event.target.value)">
                                    <option value="" x-text="ed.assignee ? 'Bỏ người phụ trách' : 'Chưa giao'"></option>
                                    <template x-if="ed.assignee"><option selected :value="ed.assignee.type + ':' + ed.assignee.id" x-text="(ed.assignee.name)"></option></template>
                                    <template x-for="m in (assignees ? assignees.members : [])" :key="m.id"><option :value="'member:' + m.id" x-text="(m.name)"></option></template>
                                    <template x-if="assignees && assignees.teammate && assignees.teammate.eligible"><option :value="'teammate:' + assignees.teammate.id" x-text="'AI · ' + assignees.teammate.name"></option></template>
                                </select>
                            </div>
                            <div>
                                <p class="p-label mb-1">Cột công việc</p>
                                <div class="flex flex-wrap gap-1"><template x-for="(v, k) in L.status" :key="k"><button type="button" class="px-2.5 h-7 rounded-full text-[12px] border" :class="ed.status === k ? 'border-brand bg-[#EFF8FF] font-semibold' : 'border-line hover:border-brand'" @click="ed.status !== k && itemDo('item_move', { status: k })" x-text="v[0]"></button></template></div>
                            </div>
                            {{-- duyệt & đăng --}}
                            <div class="rounded-xl border border-line bg-white p-3 space-y-2">
                                <p class="font-semibold">Duyệt &amp; đăng</p>
                                <template x-if="ed.approval === 'pending'"><p class="text-[12.5px] text-muted">Đang chờ duyệt<span x-show="ed.requested_at" x-text="' từ ' + vnTime(ed.requested_at)"></span>.</p></template>
                                <template x-if="ed.approval === 'rejected'"><p class="text-[12.5px] text-danger">Bị từ chối / trả lại — xem lý do ở phần trao đổi, sửa rồi gửi duyệt lại.</p></template>
                                <div class="flex flex-wrap gap-1.5">
                                    <button type="button" x-show="ed.approval !== 'pending' && ed.approval !== 'approved'" class="p-btn-primary p-btn-sm" @click="itemDo('item_request')">Gửi duyệt</button>
                                    <button type="button" x-show="ed.approval === 'pending'" class="p-btn-primary p-btn-sm" :disabled="busy" @click="approveItem(ed.id, ed.updated_at, ed.title)"><svg x-show="doing === 'a' + ed.id" class="w-3.5 h-3.5 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3"/></svg><x-portal.icon name="check" class="w-4 h-4" x-show="doing !== 'a' + ed.id"/>Duyệt</button>
                                    <button type="button" x-show="ed.approval === 'pending'" class="p-btn-default p-btn-sm" @click="openSchedule('approve')">Duyệt &amp; lên lịch</button>
                                    <button type="button" x-show="ed.approval === 'pending'" class="p-btn-default p-btn-sm text-danger" :disabled="busy" @click="rejectItem(ed.id, ed.updated_at, ed.title)">Từ chối</button>
                                    <button type="button" x-show="ed.approval === 'pending'" class="p-btn-ghost p-btn-sm" title="Ghi lý do vào trao đổi, chuyển bài về Đang làm (không cần quyền duyệt)" @click="returnItem(ed.id, ed.title)">Trả lại</button>
                                    <button type="button" x-show="ed.approval === 'approved'" class="p-btn-primary p-btn-sm" @click="openSchedule()">Lên lịch đăng</button>
                                    <button type="button" x-show="ed.approval === 'approved'" class="p-btn-default p-btn-sm" @click="openSchedule('now')"><x-portal.icon name="bolt" class="w-4 h-4"/>Đăng ngay</button>
                                    <button type="button" x-show="!ed.posted" class="p-btn-default p-btn-sm" @click="ask('Đánh dấu bài đã được đăng tay (ngoài hệ thống)?', { ok: 'Đã đăng tay' }).then((ok) => ok && itemDo('item_posted'))">Đã đăng tay</button>
                                </div>
                                <template x-if="schedule"><div class="border-t border-line pt-2 space-y-2">
                                    <p class="text-[12.5px] font-medium" x-text="schedule.mode === 'approve' ? 'Duyệt rồi đăng lên kênh đã nối' : (schedule.now ? 'Đăng ngay lên kênh đã nối' : 'Đăng lên kênh đã nối')"></p>
                                    <template x-for="a in cfg.accounts.filter((a) => a.platform === ed.platform)" :key="a.id"><label class="flex items-center gap-2"><input type="checkbox" :value="a.id" x-model.number="schedule.accounts"><span x-text="a.name"></span></label></template>
                                    <p x-show="!cfg.accounts.some((a) => a.platform === ed.platform)" class="text-[12px] text-danger">Chưa nối kênh <span x-text="plat(ed.platform).label"></span> — nối ở tab Kênh trước.</p>
                                    <label x-show="schedule.mode !== 'schedule'" class="flex items-center gap-2 text-[12.5px]"><input type="checkbox" x-model="schedule.now">Đăng ngay (không hẹn giờ)</label>
                                    <div x-show="!schedule.now" class="grid grid-cols-[1fr_96px] gap-2"><input type="date" x-model="schedule.date" class="p-input h-8"><input type="time" x-model="schedule.time" class="p-input h-8"></div>
                                    <div class="flex gap-1.5"><button type="button" class="p-btn-primary p-btn-sm" :disabled="busy" @click="doSchedule()"><span x-show="busy">Đang gửi…</span><span x-show="!busy" x-text="schedule.mode === 'approve' ? (schedule.now ? 'Duyệt & đăng ngay' : 'Duyệt & lên lịch') : (schedule.now ? 'Đăng ngay' : 'Xác nhận lịch')"></span></button><button type="button" class="p-btn-ghost p-btn-sm" @click="schedule = null">Huỷ</button></div>
                                </div></template>
                                <template x-for="p in ed.publications" :key="p.id">
                                    <div class="flex items-center gap-2 text-[12.5px] border-t border-line pt-2">
                                        <span class="inline-grid place-items-center w-5 h-5 rounded-full text-white text-[9px] font-bold shrink-0" :style="plat(p.platform).icon ? 'background:url(' + plat(p.platform).icon + ') center/cover;border-radius:22%' : 'background:' + plat(p.platform).color" x-text="plat(p.platform).icon ? '' : plat(p.platform).short"></span>
                                        <span class="flex-1 truncate" x-text="(p.social_account && p.social_account.name) || plat(p.platform).label"></span>
                                        <span :class="tag('publication', p.status)[1]" x-text="tag('publication', p.status)[0]"></span>
                                        <span class="text-muted" x-text="vnTime(p.sent_at || p.publish_at)"></span>
                                        <a x-show="p.platform_url" :href="p.platform_url" target="_blank" rel="noopener" class="text-brand">Xem</a>
                                        <button type="button" x-show="p.status === 'scheduled'" class="text-danger" @click="cancelPublication(p)">Huỷ</button>
                                        <button type="button" x-show="p.status === 'failed' || p.status === 'unknown'" class="text-brand font-medium" @click="resendPublication(p)">Gửi lại</button>
                                        <button type="button" x-show="p.status === 'unknown' || p.status === 'failed'" class="text-muted hover:text-ink" title="Bài thật ra đã lên nền tảng" @click="markSentPublication(p)">Đã lên</button>
                                    </div>
                                    <p x-show="p.status === 'failed' && p.error_message" class="text-[11.5px] text-danger -mt-1 pl-7" x-text="(p.error_message)"></p>
                                </template>
                            </div>
                            {{-- trao đổi --}}
                            <div>
                                <p class="p-label mb-1.5">Trao đổi</p>
                                <div class="space-y-2 max-h-[260px] overflow-y-auto">
                                    <template x-for="m in ed.messages" :key="m.id">
                                        <div class="rounded-lg px-2.5 py-1.5" :class="m.author_type === 'system' ? 'text-muted text-[12px] italic' : 'bg-white border border-line'">
                                            <p class="text-[11px] text-muted" x-show="m.author_type !== 'system'" x-text="(m.author_name || 'Thành viên') + ' · ' + vnTime(m.created_at)"></p>
                                            <p class="whitespace-pre-line" x-text="(m.body)"></p>
                                        </div>
                                    </template>
                                    <p x-show="!ed.messages.length" class="text-muted text-[12px]">Chưa có trao đổi.</p>
                                </div>
                                <div class="flex gap-1.5 mt-2"><input x-model="msg" @keydown.enter.prevent="sendMessage()" class="p-input h-9 flex-1" placeholder="Ghi chú cho người làm / người duyệt…"><button type="button" class="p-btn-default h-9" @click="sendMessage()">Gửi</button></div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- chân ngăn --}}
            <div class="px-5 py-3 border-t border-line flex flex-wrap items-center gap-2 bg-white">
                <template x-if="ed.id">
                    <div class="flex gap-1">
                        <button type="button" class="p-btn-ghost p-btn-sm" @click="itemDo('item_duplicate')"><x-portal.icon name="copy" class="w-4 h-4"/>Nhân bản</button>
                        <button type="button" class="p-btn-ghost p-btn-sm" @click="itemDo(ed.archived ? 'item_unarchive' : 'item_archive')"><x-portal.icon name="folder" class="w-4 h-4"/><span x-text="ed.archived ? 'Bỏ lưu trữ' : 'Lưu trữ'"></span></button>
                        <button type="button" class="p-btn-ghost p-btn-sm text-danger" @click="deleteItem(ed.id, ed.title)"><x-portal.icon name="trash" class="w-4 h-4"/>Xoá</button>
                    </div>
                </template>
                <div class="ml-auto flex gap-2">
                    <button type="button" class="p-btn-ghost" @click="ed = null">Đóng</button>
                    <button type="button" class="p-btn-primary" :disabled="busy || ed.loading" @click="save()"><x-portal.icon name="save" class="w-4 h-4"/><span x-text="busy ? 'Đang lưu…' : (ed.id ? 'Lưu thay đổi' : (ed.platforms.length > 1 ? 'Tạo ' + ed.platforms.length + ' bài' : 'Tạo bài nháp'))"></span></button>
                </div>
            </div>
        </div>
        </template>
    </div>
</div>

{{-- ===== Bộ chọn media ===== --}}
<div x-show="picker" x-cloak class="fixed inset-0 z-[55] bg-black/50 grid place-items-center p-4" @keydown.escape.window="picker = null">
    <div class="p-card w-full max-w-4xl h-[80vh] flex flex-col" @click.outside="picker = null">
        <template x-if="picker"><div class="flex flex-col h-full min-h-0">
            <div class="px-4 pt-3 border-b border-line flex items-center gap-1">
                <template x-for="t in [['lib', 'Thư viện marketing'], ['upload', 'Tải lên'], ['products', 'Ảnh sản phẩm']{{ $pr === 'admin' ? ", ['opg', 'Kho file hệ thống']" : '' }}]" :key="t[0]">
                    <button type="button" class="p-tab" :class="picker.tab === t[0] ? 'p-tab-active' : ''" @click="pickerTab(t[0])" x-text="t[1]"></button>
                </template>
                <button type="button" class="ml-auto p-btn-ghost p-btn-sm !px-1.5" @click="picker = null"><x-portal.icon name="x" class="w-5 h-5"/></button>
            </div>
            <div class="px-4 py-2.5 flex gap-2 items-center" x-show="picker.tab !== 'upload'">
                <input x-model="picker.q" @keydown.enter.prevent="loadPicker()" class="p-input h-9 flex-1" placeholder="Tìm theo tên…"><button type="button" class="p-btn-default h-9" @click="loadPicker()">Tìm</button>
                <template x-if="picker.tab === 'opg' && picker.path"><button type="button" class="p-btn-ghost h-9" @click="picker.path = picker.path.split('/').slice(0, -1).join('/'); loadPicker()">← Lên</button></template>
            </div>
            <div class="flex-1 overflow-y-auto px-4 pb-4">
                <template x-if="picker.tab === 'upload'">
                    <label class="h-full min-h-[240px] flex flex-col items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-line text-muted cursor-pointer hover:border-brand mt-3" @dragover.prevent @drop.prevent="upload($event.dataTransfer.files)">
                        <x-portal.icon name="upload" class="w-8 h-8"/><p class="text-[14px]">Kéo thả hoặc bấm để chọn ảnh / video</p><p class="text-[12px]">JPG, PNG, WEBP, GIF ≤ 8 MB · MP4, MOV ≤ 100 MB</p>
                        <input type="file" multiple accept="image/*,video/mp4,video/quicktime" class="hidden" @change="upload($event.target.files)">
                    </label>
                </template>
                <p x-show="picker.error" class="text-danger text-[13px] py-4" x-text="picker.error"></p>
                <div x-show="picker.loading" class="grid grid-cols-3 md:grid-cols-5 gap-2"><template x-for="i in 10"><div class="p-skel aspect-square rounded-xl"></div></template></div>
                <div x-show="!picker.loading && picker.tab === 'opg' && picker.dirs.length" class="flex flex-wrap gap-1.5 mb-2"><template x-for="d in picker.dirs" :key="d"><button type="button" class="p-chip" @click="picker.path = d; loadPicker()"><x-portal.icon name="folder" class="w-3.5 h-3.5"/><span x-text="d.split('/').pop()"></span></button></template></div>
                <div x-show="!picker.loading && picker.tab !== 'upload'" class="grid grid-cols-3 md:grid-cols-5 gap-2">
                    <template x-for="(x, i) in picker.items" :key="(x.id || x.path || x.url) + i">
                        <button type="button" class="relative aspect-square rounded-xl overflow-hidden bg-black/[.05] border-2 transition text-left"
                                :class="picker.tab === 'lib' && has(x.id) ? 'border-brand' : 'border-transparent hover:border-brand'"
                                @click="picker.tab === 'lib' ? (has(x.id) ? ed.media.splice(ed.media.findIndex((m) => m.id === x.id), 1) : addMedia(x)) : importMedia(x)">
                            <template x-if="(x.kind || x.type) === 'video'"><video :src="x.url" class="w-full h-full object-cover" muted></video></template>
                            <template x-if="(x.kind || x.type) !== 'video'"><img :src="x.url" loading="lazy" class="w-full h-full object-cover" alt=""></template>
                            <span class="absolute inset-x-0 bottom-0 px-1.5 py-1 bg-gradient-to-t from-black/70 to-transparent text-white text-[10.5px] truncate" x-text="x.name"></span>
                            <span x-show="picker.tab === 'lib' && has(x.id)" class="absolute top-1.5 right-1.5 w-6 h-6 grid place-items-center rounded-full bg-brand text-white"><x-portal.icon name="check" class="w-4 h-4"/></span>
                            <span x-show="x.busy" class="absolute inset-0 grid place-items-center bg-white/70 text-[12px]">Đang thêm…</span>
                        </button>
                    </template>
                </div>
                <p x-show="!picker.loading && picker.tab !== 'upload' && !picker.items.length && !picker.error" class="text-center text-muted py-10">Không có file nào</p>
            </div>
            <div class="px-4 py-2.5 border-t border-line flex items-center"><p class="text-[12px] text-muted flex-1" x-text="picker.tab === 'lib' ? 'Bấm để chọn / bỏ chọn' : 'Bấm ảnh để đưa vào thư viện marketing và gắn vào bài'"></p><button type="button" class="p-btn-primary" @click="picker = null">Xong (<span x-text="ed ? ed.media.length : 0"></span>)</button></div>
        </div></template>
    </div>
</div>

{{-- ===== Chiến dịch: xem bài + báo cáo ===== --}}
<div x-show="camp" x-cloak class="fixed inset-0 z-50 flex justify-end" @keydown.escape.window="if (!ed && !confirmBox) camp = null">
    <div class="absolute inset-0 bg-black/40" @click="camp = null"></div>
    <div class="relative w-full max-w-[860px] h-full bg-white shadow-2xl flex flex-col" x-show="camp" x-transition:enter="transition duration-200" x-transition:enter-start="translate-x-8 opacity-0">
        <template x-if="camp"><div class="flex flex-col h-full min-h-0">
            <div class="px-5 py-3 border-b border-line flex items-center gap-3">
                <div class="flex-1 min-w-0"><p class="text-[12px] text-muted">Chiến dịch</p>
                    <p x-show="!camp.edit" class="font-semibold text-[16px] truncate" x-text="camp.loading ? 'Đang tải…' : camp.name"></p>
                    <input x-show="camp.edit" x-model="camp.name" class="p-input h-9 w-full"></div>
                <template x-if="!camp.loading"><span :class="tag('campaign', camp.campaign.archived_at ? 'archived' : camp.campaign.campaign_status)[1]" x-text="tag('campaign', camp.campaign.archived_at ? 'archived' : camp.campaign.campaign_status)[0]"></span></template>
                <button type="button" x-show="!camp.loading && !camp.edit" class="p-btn-ghost p-btn-sm" @click="camp.edit = true"><x-portal.icon name="edit" class="w-4 h-4"/>Sửa tên</button>
                <button type="button" class="p-btn-ghost p-btn-sm !px-1.5" @click="camp = null"><x-portal.icon name="x" class="w-5 h-5"/></button>
            </div>
            <div x-show="camp.loading" class="p-6 space-y-3"><div class="p-skel h-20"></div><div class="p-skel h-60"></div></div>
            <template x-if="!camp.loading"><div class="flex-1 overflow-y-auto p-5 space-y-4 text-[13px]">
                <template x-if="camp.edit"><div class="rounded-xl border border-line p-3 space-y-2"><label class="grid gap-1"><span class="p-label">Ghi chú</span><textarea x-model="camp.notes" rows="3" class="p-input h-auto py-2"></textarea></label>
                    <div class="flex gap-2"><button type="button" class="p-btn-primary p-btn-sm" @click="saveCampaign()">Lưu</button><button type="button" class="p-btn-ghost p-btn-sm" @click="camp.edit = false">Huỷ</button></div></div></template>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
                    <div class="rounded-xl border border-line p-3"><p class="text-[11.5px] text-muted">Thời gian</p><p class="font-semibold" x-text="camp.campaign.starts_on.split('-').reverse().slice(0, 2).join('/') + ' – ' + camp.campaign.ends_on.split('-').reverse().join('/')"></p></div>
                    <div class="rounded-xl border border-line p-3"><p class="text-[11.5px] text-muted">Bài</p><p class="font-semibold" x-text="camp.posts.length + ' bài'"></p></div>
                    <template x-if="camp.report"><div class="rounded-xl border border-line p-3"><p class="text-[11.5px] text-muted">Đã đăng / quá hạn</p><p class="font-semibold"><span x-text="camp.report.items.published + camp.report.items.posted_manually"></span> / <span class="text-danger" x-text="camp.report.items.overdue"></span></p></div></template>
                    <template x-if="camp.report"><div class="rounded-xl border border-line p-3"><p class="text-[11.5px] text-muted">Tương tác</p><p class="font-semibold" x-text="(camp.report.post_metrics.likes + camp.report.post_metrics.comments + camp.report.post_metrics.shares).toLocaleString('vi')"></p></div></template>
                </div>
                <template x-if="camp.campaign.form && camp.campaign.form.brief"><div class="rounded-xl bg-black/[.03] p-3"><p class="p-label mb-1">Mục tiêu / brief</p><p class="whitespace-pre-line" x-text="camp.campaign.form.brief"></p></div></template>
                <div>
                    <p class="p-label mb-2">Bài trong chiến dịch</p>
                    <div class="divide-y divide-line rounded-xl border border-line">
                        <template x-for="p in camp.posts" :key="p.id">
                            <button type="button" class="w-full text-left px-3 py-2.5 flex items-start gap-3 hover:bg-black/[.02]" @click="openItem(p.id)">
                                <span class="inline-grid place-items-center w-6 h-6 rounded-full text-white text-[10px] font-bold shrink-0 mt-0.5" :style="plat(p.body && p.body.platform).icon ? 'background:url(' + plat(p.body && p.body.platform).icon + ') center/cover;border-radius:22%' : 'background:' + plat(p.body && p.body.platform).color" x-text="plat(p.body && p.body.platform).icon ? '' : plat(p.body && p.body.platform).short"></span>
                                <div class="flex-1 min-w-0"><p class="font-medium truncate" x-text="p.title"></p><p class="text-[12px] text-muted line-clamp-1" x-text="(p.body && p.body.text) || ''"></p></div>
                                <span class="text-[11.5px] text-muted whitespace-nowrap" x-text="vnTime(p.due_at)"></span>
                                <span :class="tag('lifecycle', p.lifecycle && p.lifecycle.state)[1]" x-text="tag('lifecycle', p.lifecycle && p.lifecycle.state)[0]"></span>
                            </button>
                        </template>
                        <p x-show="!camp.posts.length" class="px-3 py-6 text-center text-muted">AI đang viết hoặc chiến dịch chưa có bài.</p>
                    </div>
                </div>
            </div></template>
            <div class="px-5 py-3 border-t border-line flex gap-2" x-show="!camp.loading">
                <a :href="'?tab=calendar&campaign=' + camp.id + (camp.campaign ? '&month=' + camp.campaign.starts_on.slice(0, 7) : '')" class="p-btn-default p-btn-sm">Xem trên lịch</a>
                <button type="button" class="p-btn-default p-btn-sm" @click="newLink({ plan_id: camp.id, utm_campaign: 'opg-c' + camp.id, label: camp.name })">Tạo link theo dõi</button>
                <button type="button" class="p-btn-ghost p-btn-sm ml-auto" @click="openNew({ plan_id: camp.id })"><x-portal.icon name="plus" class="w-4 h-4"/>Thêm bài</button>
            </div>
        </div></template>
    </div>
</div>

{{-- ===== Tạo chiến dịch (AI viết loạt bài) ===== --}}
@isset($opts)
<div x-show="campForm" x-cloak class="fixed inset-0 z-50 flex justify-end" @keydown.escape.window="campForm = null">
    <div class="absolute inset-0 bg-black/40" @click="campForm = null"></div>
    <div class="relative w-full max-w-[720px] h-full bg-white shadow-2xl flex flex-col">
        <template x-if="campForm"><div class="flex flex-col h-full min-h-0">
            <div class="px-5 py-3 border-b border-line flex items-center"><div class="flex-1"><p class="font-semibold text-[16px]">Tạo chiến dịch</p><p class="text-[12px] text-muted">AI viết cả loạt bài theo hồ sơ thương hiệu; bài vào hàng Duyệt.</p></div>
                <button type="button" class="p-btn-ghost p-btn-sm !px-1.5" @click="campForm = null"><x-portal.icon name="x" class="w-5 h-5"/></button></div>
            <div class="flex-1 overflow-y-auto p-5 space-y-4 text-[13px]">
                <div class="grid md:grid-cols-2 gap-3">
                    <label class="grid gap-1 md:col-span-2"><span class="p-label">Tên chiến dịch</span><input x-model="campForm.name" maxlength="120" class="p-input h-10" placeholder="VD: Pop-up TÊN HÃNG cuối năm"></label>
                    <label class="grid gap-1" x-show="cfg.projects.length > 1"><span class="p-label">Thương hiệu</span><select x-model="campForm.project_id" class="p-input h-9">@foreach($opts['projects'] ?? $projects as $p)<option value="{{ $p['id'] }}">{{ $p['name'] }}</option>@endforeach</select></label>
                    <label class="grid gap-1"><span class="p-label">Ngành</span><select x-model="campForm.industry" class="p-input h-9"><option value="">Chọn ngành…</option>@foreach($opts['industries'] ?? [] as $o)<option value="{{ $o['key'] }}">{{ $o['label'] }}</option>@endforeach</select></label>
                </div>
                <label class="grid gap-1"><span class="p-label">Mục tiêu &amp; nội dung chính</span><textarea x-model="campForm.brief" rows="5" maxlength="5000" class="p-input h-auto py-2" placeholder="Bán gì, điểm mạnh, ưu đãi, muốn khách làm gì (nhắn tin, đến cửa hàng, mua online…)"></textarea></label>
                <div><span class="p-label">Kênh</span>
                    <div class="flex flex-wrap gap-1.5 mt-1">@foreach($opts['platforms'] ?? [] as $p)
                        <label class="inline-flex items-center gap-1.5 h-8 pl-1 pr-3 rounded-full border border-line cursor-pointer has-[:checked]:border-brand has-[:checked]:bg-[#EFF8FF]"><input type="checkbox" class="sr-only" value="{{ $p['key'] }}" x-model="campForm.platforms">{!! $pf($p['key'], 24) !!}{{ $p['label'] }}</label>
                    @endforeach</div>
                    <p class="text-[11.5px] text-muted mt-1">Chỉ hiện kênh dịch vụ đang đăng được.</p></div>
                <div class="grid grid-cols-3 gap-3">
                    <label class="grid gap-1"><span class="p-label">Số bài / kênh</span><input type="number" min="1" max="60" x-model.number="campForm.post_count" class="p-input h-9"></label>
                    <label class="grid gap-1"><span class="p-label">Bắt đầu</span><input type="date" x-model="campForm.starts_on" class="p-input h-9"></label>
                    <label class="grid gap-1"><span class="p-label">Kết thúc</span><input type="date" x-model="campForm.ends_on" class="p-input h-9"></label>
                </div>
                <p class="text-[12px]" :class="campForm.post_count * Math.max(1, campForm.platforms.length) > 0 ? 'text-muted' : ''">AI sẽ viết <b x-text="campForm.post_count * Math.max(1, campForm.platforms.length)"></b> bài (tính vào hạn mức bài AI của tháng).</p>
                <div class="grid md:grid-cols-2 gap-3">
                    <label class="grid gap-1"><span class="p-label">Khách hàng mục tiêu</span><input x-model="campForm.audience_text" maxlength="500" class="p-input h-9" placeholder="VD: Nữ 22–35, dân văn phòng TP.HCM"></label>
                    <label class="grid gap-1"><span class="p-label">Liên hệ / nơi mua</span><input x-model="campForm.contact" maxlength="500" class="p-input h-9" placeholder="Inbox fanpage, Shopee Mall…"></label>
                    <label class="grid gap-1"><span class="p-label">Giọng văn</span><select x-model="campForm.style" class="p-input h-9">@foreach($opts['styles'] ?? [] as $o)<option value="{{ $o['key'] }}">{{ $o['label'] }}</option>@endforeach</select></label>
                    <label class="grid gap-1"><span class="p-label">Độ dài</span><select x-model="campForm.length" class="p-input h-9">@foreach($opts['lengths'] ?? [] as $o)<option value="{{ $o['key'] }}">{{ $o['label'] }}</option>@endforeach</select></label>
                    <label class="grid gap-1 md:col-span-2"><span class="p-label">Công thức viết</span><select x-model="campForm.formula" class="p-input h-9">@foreach($opts['formulas'] ?? [] as $o)<option value="{{ $o['key'] }}">{{ $o['label'] }}{{ ! empty($o['subtitle']) ? ' — '.$o['subtitle'] : '' }}</option>@endforeach</select></label>
                </div>
            </div>
            <div class="px-5 py-3 border-t border-line flex justify-end gap-2"><button type="button" class="p-btn-ghost" @click="campForm = null">Huỷ</button>
                <button type="button" class="p-btn-primary" :disabled="busy || !campForm.name || !campForm.brief || !campForm.industry" @click="createCampaign()"><x-portal.icon name="bolt" class="w-4 h-4"/><span x-text="busy ? 'Đang tạo…' : 'Tạo & để AI viết'"></span></button></div>
        </div></template>
    </div>
</div>
@endisset

{{-- ===== Tạo link theo dõi ===== --}}
<div x-show="linkForm" x-cloak class="fixed inset-0 z-50 bg-black/40 grid place-items-center p-4" @keydown.escape.window="linkForm = null">
    <div class="p-card w-full max-w-lg p-5 text-[13px] space-y-3" @click.outside="linkForm = null">
        <p class="font-semibold text-[15px]">Tạo link theo dõi</p>
        <template x-if="linkForm"><div class="space-y-3">
            <div class="inline-flex rounded-xl bg-black/[.04] p-0.5"><button type="button" class="px-3 h-8 rounded-[10px]" :class="linkForm.mode === 'product' ? 'bg-white shadow-btn font-semibold' : 'text-muted'" @click="linkForm.mode = 'product'">Sản phẩm hệ thống</button><button type="button" class="px-3 h-8 rounded-[10px]" :class="linkForm.mode === 'url' ? 'bg-white shadow-btn font-semibold' : 'text-muted'" @click="linkForm.mode = 'url'">Link bất kỳ</button></div>
            @if($products)
            <label class="grid gap-1" x-show="linkForm.mode === 'product'"><span class="p-label">Sản phẩm</span><select x-model="linkForm.product_id" class="p-input h-9"><option value="">Chọn sản phẩm…</option>@foreach($products as $p)<option value="{{ $p->id }}">{{ $p->code }} · {{ \Illuminate\Support\Str::limit($p->name, 60) }}</option>@endforeach</select></label>
            @else
            <p x-show="linkForm.mode === 'product'" class="text-muted">Mở tab Link theo dõi để chọn sản phẩm.</p>
            @endif
            <label class="grid gap-1" x-show="linkForm.mode === 'url'"><span class="p-label">Link đích</span><input x-model="linkForm.destination" type="url" class="p-input h-9" placeholder="https://…"></label>
            <label class="grid gap-1"><span class="p-label">Nhãn <span class="text-muted font-normal">(để nhận ra link)</span></span><input x-model="linkForm.label" maxlength="120" class="p-input h-9" placeholder="VD: Bio TikTok tháng 12"></label>
            <label class="grid gap-1" x-show="cfg.projects.length > 1"><span class="p-label">Thương hiệu</span><select x-model="linkForm.project_id" class="p-input h-9"><template x-for="p in cfg.projects" :key="p.id"><option :value="p.id" x-text="p.name"></option></template></select></label>
            <div><span class="p-label">Nguồn (utm_source)</span>
                <div class="flex flex-wrap gap-1 mt-1">@foreach(['facebook', 'instagram', 'tiktok', 'youtube', 'zalo', 'email', 'kol'] as $s)<button type="button" class="px-2.5 h-7 rounded-full border text-[12px]" :class="linkForm.utm_source === '{{ $s }}' ? 'border-brand bg-[#EFF8FF] font-semibold' : 'border-line'" @click="linkForm.utm_source = '{{ $s }}'">{{ $s }}</button>@endforeach</div>
                <input x-model="linkForm.utm_source" class="p-input h-9 mt-1.5 w-full" placeholder="hoặc gõ nguồn khác"></div>
            <div class="grid grid-cols-2 gap-3"><label class="grid gap-1"><span class="p-label">utm_medium</span><input x-model="linkForm.utm_medium" class="p-input h-9" placeholder="social"></label><label class="grid gap-1"><span class="p-label">utm_campaign</span><input x-model="linkForm.utm_campaign" class="p-input h-9" placeholder="trống = opg-mãSP"></label></div>
        </div></template>
        <div class="flex justify-end gap-2"><button type="button" class="p-btn-ghost" @click="linkForm = null">Huỷ</button><button type="button" class="p-btn-primary" :disabled="busy || !linkForm || (linkForm.mode === 'product' ? !linkForm.product_id : !linkForm.destination)" @click="createLink()">Tạo link</button></div>
    </div>
</div>

{{-- ===== Thống kê link ===== --}}
<div x-show="linkView" x-cloak class="fixed inset-0 z-50 flex justify-end" @keydown.escape.window="linkView = null">
    <div class="absolute inset-0 bg-black/40" @click="linkView = null"></div>
    <div class="relative w-full max-w-[760px] h-full bg-white shadow-2xl flex flex-col">
        <template x-if="linkView"><div class="flex flex-col h-full min-h-0">
            <div class="px-5 py-3 border-b border-line flex items-center gap-3">
                <div class="flex-1 min-w-0"><p class="text-[12px] text-muted">Thống kê link</p><p class="font-semibold text-[16px] truncate" x-text="linkView.link ? (linkView.link.label || linkView.link.short_url) : 'Đang tải…'"></p></div>
                <div class="inline-flex rounded-xl bg-black/[.04] p-0.5"><template x-for="d in [7, 30, 90, 365]" :key="d"><button type="button" class="px-2.5 h-7 rounded-[10px] text-[12px]" :class="linkView.days === d ? 'bg-white shadow-btn font-semibold' : 'text-muted'" @click="openLink(linkView.id, d)" x-text="d === 365 ? '1 năm' : d + ' ngày'"></button></template></div>
                <button type="button" class="p-btn-ghost p-btn-sm !px-1.5" @click="linkView = null"><x-portal.icon name="x" class="w-5 h-5"/></button>
            </div>
            <div class="flex-1 overflow-y-auto p-5 space-y-4 text-[13px]" x-show="linkView.stats">
                <template x-if="linkView.link"><div class="rounded-xl bg-black/[.03] p-3 flex items-center gap-2"><a :href="linkView.link.short_url" target="_blank" class="text-brand font-semibold" x-text="linkView.link.short_url"></a><button type="button" class="text-muted hover:text-brand" @click="copy(linkView.link.short_url)"><x-portal.icon name="copy" class="w-4 h-4"/></button><span class="text-muted truncate flex-1" x-text="'→ ' + linkView.link.target_url"></span></div></template>
                <template x-if="linkView.stats"><div class="grid grid-cols-2 gap-3"><div class="rounded-xl border border-line p-3"><p class="text-[12px] text-muted">Lượt bấm</p><p class="text-[22px] font-bold" x-text="linkView.stats.clicks.toLocaleString('vi')"></p></div><div class="rounded-xl border border-line p-3"><p class="text-[12px] text-muted">Người bấm (không trùng)</p><p class="text-[22px] font-bold" x-text="linkView.stats.unique_clicks.toLocaleString('vi')"></p></div></div></template>
                <div class="h-[220px]"><canvas id="mkt-link-chart"></canvas></div>
                <template x-if="linkView.stats"><div class="grid md:grid-cols-2 gap-4">
                    <div><p class="p-label mb-2">Theo nguồn</p>
                        <template x-for="c in linkView.stats.by_channel" :key="c.channel"><div class="mb-2"><div class="flex justify-between text-[12.5px]"><span x-text="c.channel || 'Trực tiếp'"></span><span class="tabular-nums" x-text="c.clicks"></span></div><div class="h-1.5 rounded-full bg-black/[.06] mt-0.5"><div class="h-full rounded-full bg-brand" :style="'width:' + (100 * c.clicks / Math.max(1, linkView.stats.clicks)) + '%'"></div></div></div></template>
                        <p x-show="!linkView.stats.by_channel.length" class="text-muted">Chưa có lượt bấm.</p></div>
                    <div><p class="p-label mb-2">Theo quốc gia</p>
                        <template x-for="c in linkView.stats.by_country" :key="c.country"><div class="flex justify-between text-[12.5px] py-1 border-b border-line"><span x-text="c.country || 'Không rõ'"></span><span class="tabular-nums" x-text="c.clicks"></span></div></template>
                        <p x-show="!linkView.stats.by_country.length" class="text-muted">Chưa có lượt bấm.</p></div>
                </div></template>
            </div>
            <div x-show="linkView.loading && !linkView.stats" class="p-6"><div class="p-skel h-60"></div></div>
        </div></template>
    </div>
</div>

{{-- ===== Hộp thư: 1 tin ===== --}}
<div x-show="inboxView" x-cloak class="fixed inset-0 z-50 flex justify-end" @keydown.escape.window="inboxView = null">
    <div class="absolute inset-0 bg-black/40" @click="inboxView = null"></div>
    <div class="relative w-full max-w-[640px] h-full bg-white shadow-2xl flex flex-col">
        <template x-if="inboxView"><div class="flex flex-col h-full min-h-0">
            <div class="px-5 py-3 border-b border-line flex items-center gap-3">
                <template x-if="inboxView.item"><div class="flex-1 min-w-0"><p class="font-semibold" x-text="inboxView.item.author_name || 'Ẩn danh'"></p><p class="text-[12px] text-muted" x-text="(L.inboxKind[inboxView.item.kind] || '') + ' · ' + (inboxView.item.platform_label || '') + ' · ' + vnTime(inboxView.item.platform_created_at || inboxView.item.created_at)"></p></div></template>
                <button type="button" class="p-btn-ghost p-btn-sm !px-1.5 ml-auto" @click="inboxView = null"><x-portal.icon name="x" class="w-5 h-5"/></button>
            </div>
            <div x-show="inboxView.loading" class="p-6"><div class="p-skel h-40"></div></div>
            <template x-if="!inboxView.loading && inboxView.item"><div class="flex-1 overflow-y-auto p-5 space-y-3 text-[13px]">
                <template x-for="t in inboxView.thread" :key="t.id"><div class="rounded-xl bg-black/[.03] px-3 py-2"><p class="text-[11px] text-muted" x-text="t.author_name"></p><p x-text="t.body"></p></div></template>
                <div class="rounded-xl border border-brand/40 bg-[#EFF8FF] px-3 py-2.5"><p class="whitespace-pre-line" x-text="inboxView.item.body"></p>
                    <div class="flex flex-wrap gap-1.5 mt-2"><span :class="tag('inboxStatus', inboxView.item.status)[1]" x-text="tag('inboxStatus', inboxView.item.status)[0]"></span>
                        <template x-if="inboxView.item.sentiment"><span :class="tag('sentiment', inboxView.item.sentiment)[1]" x-text="tag('sentiment', inboxView.item.sentiment)[0]"></span></template>
                        <template x-if="inboxView.item.category"><span class="p-tag-gray" x-text="L.inboxCategory[inboxView.item.category] || inboxView.item.category"></span></template></div></div>
                <p class="p-label">Trả lời</p>
                <template x-for="r in inboxView.replies" :key="r.id"><div class="rounded-xl border border-line px-3 py-2 ml-8"><div class="flex items-center gap-2 text-[11px] text-muted"><span x-text="((r.created_by && r.created_by.name) || '')"></span><span class="ml-auto p-tag-gray" x-text="L.reply[r.status] || r.status"></span></div><p class="whitespace-pre-line mt-0.5" x-text="r.body"></p>
                    <p x-show="r.error_message" class="text-[11.5px] text-danger mt-1" x-text="(r.error_message)"></p>
                    <p x-show="r.decision_note" class="text-[11.5px] text-muted mt-1" x-text="'Ghi chú duyệt: ' + r.decision_note"></p>
                    <div class="flex flex-wrap gap-1 mt-1.5" x-show="['pending_approval', 'failed', 'unknown'].includes(r.status) || (r.status === 'sent' && r.auto && !r.undone_at)">
                        <template x-if="r.status === 'pending_approval'"><div class="flex flex-wrap gap-1"><button type="button" class="p-btn-primary p-btn-sm" :disabled="busy" @click="replyDo(r, 'approve')"><span x-text="doing === 'p' + r.id ? 'Đang gửi…' : 'Duyệt & gửi'"></span></button><button type="button" class="p-btn-default p-btn-sm text-danger" @click="replyDo(r, 'reject')">Từ chối</button><button type="button" class="p-btn-ghost p-btn-sm" @click="replyDo(r, 'cancel')">Huỷ</button></div></template>
                        <template x-if="r.status === 'failed' || r.status === 'unknown'"><div class="flex flex-wrap gap-1"><button type="button" class="p-btn-default p-btn-sm" :disabled="busy" @click="replyDo(r, 'resend')">Gửi lại</button><button type="button" x-show="r.status === 'unknown'" class="p-btn-ghost p-btn-sm" @click="replyDo(r, 'mark_sent')">Đã gửi thật</button><button type="button" class="p-btn-ghost p-btn-sm text-danger" @click="replyDo(r, 'discard')">Bỏ</button></div></template>
                        <template x-if="r.status === 'sent' && r.auto && !r.undone_at"><button type="button" class="p-btn-ghost p-btn-sm" @click="replyDo(r, 'undo')">Gỡ trả lời tự động</button></template>
                    </div></div></template>
                <p x-show="!inboxView.replies.length" class="text-muted text-[12.5px]">Chưa có trả lời.</p>
                <p x-show="inboxView.item.reply_notice" class="text-[12px] text-[#B54708]" x-text="inboxView.item.reply_notice"></p>
            </div></template>
            <template x-if="!inboxView.loading && inboxView.item"><div class="px-5 py-3 border-t border-line space-y-2">
                <textarea x-model="reply" rows="3" class="p-input h-auto py-2 w-full" :maxlength="inboxView.item.max_reply_chars || 20000" placeholder="Soạn câu trả lời… (lưu và gửi duyệt; người có quyền duyệt bấm gửi)"></textarea>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="p-btn-primary p-btn-sm" :disabled="busy || !reply.trim()" @click="sendReply()">Lưu &amp; gửi duyệt</button>
                    <button type="button" class="p-btn-default p-btn-sm" @click="aiDraft()"><x-portal.icon name="bolt" class="w-4 h-4"/>AI gợi ý</button>
                    <div class="ml-auto flex gap-1"><button type="button" x-show="inboxView.item.status !== 'done'" class="p-btn-ghost p-btn-sm" @click="inboxStatus('done')">Xong</button><button type="button" x-show="inboxView.item.status !== 'ignored'" class="p-btn-ghost p-btn-sm" @click="inboxStatus('ignored')">Bỏ qua</button><button type="button" x-show="inboxView.item.status === 'done' || inboxView.item.status === 'ignored'" class="p-btn-ghost p-btn-sm" @click="inboxStatus('open')">Mở lại</button></div>
                </div>
            </div></template>
        </div></template>
    </div>
</div>

{{-- ===== Hộp xác nhận ===== --}}
<div x-show="confirmBox" x-cloak class="fixed inset-0 z-[60] bg-black/40 grid place-items-center p-4" @keydown.escape.window="confirmBox && answer(false)">
    <template x-if="confirmBox"><div class="p-card w-full max-w-md p-5 space-y-3" @click.outside="answer(false)" x-transition>
        <p class="text-[14px] leading-relaxed" x-text="confirmBox.text"></p>
        <template x-if="confirmBox.input === 'text'"><input type="url" x-model="confirmBox.value" x-init="$nextTick(() => $el.focus())" class="p-input h-9 w-full" :placeholder="confirmBox.placeholder || ''"></template>
        <template x-if="confirmBox.input && confirmBox.input !== 'text'"><textarea x-model="confirmBox.value" x-init="$nextTick(() => $el.focus())" rows="3" class="p-input h-auto py-2 w-full" :placeholder="confirmBox.placeholder || ''"></textarea></template>
        <div class="flex justify-end gap-2"><button type="button" class="p-btn-ghost" @click="answer(false)">Thôi</button>
            <button type="button" :class="confirmBox.danger ? 'p-btn-danger' : 'p-btn-primary'" :disabled="confirmBox.input && !confirmBox.optional && !confirmBox.value.trim()" @click="answer(true)" x-text="confirmBox.ok"></button></div>
    </div></template>
</div>

{{-- ===== token chưa được cấp thao tác — tick quyền nào trên token, hoặc làm trên trang dịch vụ ===== --}}
<div x-show="grantBox" x-cloak class="fixed inset-0 z-[60] bg-black/40 grid place-items-center p-4" @keydown.escape.window="grantBox = null">
    <template x-if="grantBox"><div class="p-card w-full max-w-lg p-5 space-y-3 text-[13.5px] leading-relaxed" @click.outside="grantBox = null" x-transition>
        <div class="flex items-start gap-3">
            <span class="shrink-0 w-9 h-9 rounded-full grid place-items-center bg-[#FFFAEB] text-[#B54708] border border-amber-200"><x-portal.icon name="shield" class="w-4 h-4"/></span>
            <div class="min-w-0"><p class="font-semibold text-[15px]">Chưa làm được qua kết nối</p><p class="text-muted" x-text="grantBox.message"></p></div>
        </div>
        <div class="rounded-xl border border-amber-200 bg-[#FFFAEB] px-3.5 py-3">
            <template x-if="grantBox.code === 'permission_denied'"><p class="text-[13px]">Token đã có quyền, nhưng <b>thành viên sở hữu token</b> trên dịch vụ marketing chưa có quyền vai trò tương ứng (đăng bài / quản lý kênh / chủ — quản trị tổ chức) — nhờ chủ tổ chức cấp, hoặc làm trên trang dịch vụ.</p></template>
            <template x-if="grantBox.code === 'plan_upgrade_required'"><p class="text-[13px]">Gói dịch vụ marketing của tổ chức chưa có thao tác này qua API (cần gói API <b>pro</b>) — nâng gói, hoặc làm trên trang dịch vụ.</p></template>
            <template x-if="!['permission_denied', 'plan_upgrade_required'].includes(grantBox.code)"><div>
                <p class="font-medium mb-1">Muốn làm ngay trong hệ thống:</p>
                <ol class="list-decimal ml-5 space-y-0.5 text-[13px]">
                    <li>Trên trang dịch vụ marketing: <b>Cài đặt › API</b>, sửa token đang dán ở kết nối Marketing (social) — chọn <b>quyền cụ thể</b> (token "toàn quyền" không được cấp thao tác này).</li>
                    <li><span x-text="grantBox.permissions.length > 1 ? 'Tick đủ cả ' + grantBox.permissions.length + ' quyền' : 'Tick quyền'"></span>
                        <template x-for="p in grantBox.permissions" :key="p"><span class="inline-flex items-center gap-1 mr-1"><code class="px-1.5 py-0.5 rounded bg-black/[.06] font-mono text-[12px]" :class="p === grantBox.missing ? 'ring-1 ring-amber-400' : ''" x-text="p"></code><button type="button" class="text-brand text-[12px]" @click="copy(p)">Chép</button></span></template>
                        <template x-if="grantBox.permissions.includes('social_accounts.connect')"><span>, thêm <code class="px-1.5 py-0.5 rounded bg-black/[.06] font-mono text-[12px]" x-text="grantBox.origin"></code> vào <b>Return origins</b></span></template> → Lưu.</li>
                    <li>Thành viên sở hữu token cũng phải có quyền đó trong tổ chức (vd quyền đăng bài / quản lý kênh).</li>
                </ol>
                <p x-show="grantBox.missing" class="text-[12px] text-muted mt-1.5">Dịch vụ báo đang thiếu: <b x-text="grantBox.missing"></b>.</p>
                <p x-show="grantBox.code === 'session_required' && !grantBox.missing" class="text-[12px] text-muted mt-1.5">Nếu đã tick mà vẫn báo vậy: dịch vụ marketing chưa cập nhật bản cho phép thao tác này qua token.</p>
            </div></template>
        </div>
        <div class="flex flex-wrap justify-end gap-2">
            <template x-if="grantBox.connector"><a :href="grantBox.connector" class="p-btn-ghost">Mở kết nối</a></template>
            <button type="button" class="p-btn-default" @click="grantBox = null">Đóng</button>
            <template x-if="grantBox.open"><a :href="grantBox.open" target="_blank" rel="noopener" class="p-btn-primary" @click="grantBox = null"><x-portal.icon name="external" class="w-4 h-4"/>Mở trên dịch vụ</a></template>
        </div>
    </div></template>
</div>
