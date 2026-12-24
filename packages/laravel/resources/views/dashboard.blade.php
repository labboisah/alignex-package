@extends('alignex::layout')

@section('content')
    <div class="section-heading">
        <div>
            <h1>Assessment dashboard</h1>
            <p class="muted">Manage your content and deliver online assessments through AlignEx.</p>
        </div>
    </div>

    @if (session('status'))
        <div class="notice success" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="notice error" role="alert">
            <strong>We could not complete that action.</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="notice info">
        Candidate exam content and live supervision remain on AlignEx. Package lifecycle changes and supervisor controls are not available through the current integration API.
    </div>

    <section class="grid grid-2">
        <div class="card">
            <h2>Subjects</h2>
            @if ($subjects->isEmpty())
                <div class="empty">No subjects yet. Create one to start a question bank.</div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Subject</th><th>Banks</th><th>Actions</th></tr></thead>
                        <tbody>
                        @foreach ($subjects as $subject)
                            <tr>
                                <td>{{ $subject->name }}</td><td>{{ $subject->question_banks_count }}</td>
                                <td>
                                    <details>
                                        <summary>Edit</summary>
                                        <form class="form-stack compact-form" method="post" action="{{ route('alignex.admin.subjects.update', $subject->id) }}">
                                            @csrf @method('PUT')
                                            <label>Name<input name="name" maxlength="255" required value="{{ $subject->name }}"></label>
                                            <label>Description<textarea name="description" maxlength="5000">{{ $subject->description }}</textarea></label>
                                            <button type="submit">Save subject</button>
                                        </form>
                                    </details>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        <form class="card form-stack" method="post" action="{{ route('alignex.admin.subjects.store') }}">
            @csrf
            <h2>Create a subject</h2>
            <label>Name<input name="name" maxlength="255" required value="{{ old('name') }}"></label>
            <label>Description<textarea name="description" maxlength="5000">{{ old('description') }}</textarea></label>
            <button type="submit">Create subject</button>
        </form>
    </section>

    <section class="grid grid-2 section">
        <div class="card">
            <h2>Question banks</h2>
            @if ($banks->isEmpty())
                <div class="empty">No question banks yet.</div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Bank</th><th>Subject</th><th>Questions</th><th>Status</th><th>Actions</th></tr></thead>
                        <tbody>
                        @foreach ($banks as $bank)
                            <tr>
                                <td>{{ $bank->name }}</td><td>{{ $bank->subject?->name ?? 'Unavailable subject' }}</td><td>{{ $bank->questions_count }}</td><td><span class="pill">{{ $bank->status }}</span></td>
                                <td>
                                    <details>
                                        <summary>Edit</summary>
                                        <form class="form-stack compact-form" method="post" action="{{ route('alignex.admin.banks.update', $bank->id) }}">
                                            @csrf @method('PUT')
                                            <label>Name<input name="name" maxlength="255" required value="{{ $bank->name }}"></label>
                                            <label>Description<textarea name="description" maxlength="5000">{{ $bank->description }}</textarea></label>
                                            <label>Status<select name="status"><option value="active" @selected($bank->status === 'active')>Active</option><option value="archived" @selected($bank->status === 'archived')>Archived</option></select></label>
                                            <button type="submit">Save bank</button>
                                        </form>
                                    </details>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        <form class="card form-stack" method="post" action="{{ route('alignex.admin.banks.store') }}">
            @csrf
            <h2>Create a question bank</h2>
            <label>Subject
                <select name="subject_id" required>
                    <option value="">Choose a subject</option>
                    @foreach ($subjects as $subject)
                        <option value="{{ $subject->id }}" @selected(old('subject_id') == $subject->id)>{{ $subject->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Name<input name="name" maxlength="255" required value="{{ old('name') }}"></label>
            <label>Description<textarea name="description" maxlength="5000">{{ old('description') }}</textarea></label>
            <button type="submit" @disabled($subjects->isEmpty())>Create question bank</button>
        </form>
    </section>

    <section class="grid grid-2 section">
        <div class="card">
            <h2>Candidates</h2>
            @if ($candidates->isEmpty())
                <div class="empty">No candidates yet. Create candidates before assigning an exam.</div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Candidate</th><th>Number</th><th>Email</th><th>Actions</th></tr></thead>
                        <tbody>
                        @foreach ($candidates as $candidate)
                            <tr>
                                <td>{{ $candidate->first_name }} {{ $candidate->last_name }}</td>
                                <td>{{ $candidate->candidate_number }}</td>
                                <td>{{ $candidate->email ?: '—' }}</td>
                                <td>
                                    <details>
                                        <summary>Edit</summary>
                                        <form class="form-stack compact-form" method="post" action="{{ route('alignex.admin.candidates.update', $candidate->id) }}">
                                            @csrf @method('PUT')
                                            <label>Candidate number<input name="candidate_number" maxlength="100" required value="{{ $candidate->candidate_number }}"></label>
                                            <label>First name<input name="first_name" maxlength="100" required value="{{ $candidate->first_name }}"></label>
                                            <label>Last name<input name="last_name" maxlength="100" required value="{{ $candidate->last_name }}"></label>
                                            <label>Email<input type="email" name="email" maxlength="255" value="{{ $candidate->email }}"></label>
                                            <label>Phone<input name="phone" maxlength="30" value="{{ $candidate->phone }}"></label>
                                            <label>Status<select name="status"><option value="active" @selected($candidate->status === 'active')>Active</option><option value="archived" @selected($candidate->status === 'archived')>Archived</option></select></label>
                                            <button type="submit">Save candidate</button>
                                        </form>
                                    </details>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        <form class="card form-stack" method="post" action="{{ route('alignex.admin.candidates.store') }}">
            @csrf
            <h2>Add a candidate</h2>
            <div class="field-grid">
                <label>Candidate number<input name="candidate_number" maxlength="100" required value="{{ old('candidate_number') }}"></label>
                <label>First name<input name="first_name" maxlength="100" required value="{{ old('first_name') }}"></label>
                <label>Last name<input name="last_name" maxlength="100" required value="{{ old('last_name') }}"></label>
                <label>Email<input type="email" name="email" maxlength="255" value="{{ old('email') }}"></label>
                <label class="field-full">Phone<input name="phone" maxlength="30" value="{{ old('phone') }}"></label>
            </div>
            <button type="submit">Create candidate</button>
        </form>
    </section>

    <section class="grid grid-2 section">
        <div class="card">
            <h2>Recent questions</h2>
            @if ($questions->isEmpty())
                <div class="empty">No questions yet. Add approved questions to a bank before creating an exam.</div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Question</th><th>Bank</th><th>Type</th><th>Marks</th><th>Actions</th></tr></thead>
                        <tbody>
                        @foreach ($questions as $question)
                            <tr>
                                <td>{{ \Illuminate\Support\Str::limit($question->prompt, 100) }}</td>
                                <td>{{ $question->questionBank?->name ?? 'Unavailable question bank' }}</td>
                                <td>{{ str_replace('_', ' ', $question->question_type) }}</td>
                                <td>{{ $question->marks }}</td>
                                <td>
                                    <details>
                                        <summary>Edit</summary>
                                        <form class="form-stack compact-form edit-question-form" method="post" action="{{ route('alignex.admin.questions.update', $question->id) }}">
                                            @csrf @method('PUT')
                                            <label>Type
                                                <select name="question_type" data-edit-question-type>
                                                    @foreach (\AlignEx\Laravel\Models\Question::TYPES as $type)
                                                        <option value="{{ $type }}" @selected($question->question_type === $type)>{{ str_replace('_', ' ', ucfirst($type)) }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                            <label>Marks<input name="marks" inputmode="decimal" pattern="\d+(\.\d{1,2})?" required value="{{ $question->marks }}"></label>
                                            <label>Prompt<textarea name="prompt" maxlength="20000" required>{{ $question->prompt }}</textarea></label>
                                            <div class="form-stack edit-question-options">
                                                @foreach ($question->options as $index => $option)
                                                    <div class="option-row" data-option-row>
                                                        <input type="hidden" name="options[{{ $index }}][external_id]" value="{{ $option->external_id }}">
                                                        <label>Option {{ $index + 1 }}<input name="options[{{ $index }}][text]" maxlength="10000" required value="{{ $option->text }}"></label>
                                                        <div class="correct-single"><label class="check-row"><input type="radio" name="correct_index" value="{{ $index }}" @checked($option->is_correct)> Correct</label></div>
                                                        <div class="correct-multiple" hidden><label class="check-row"><input type="checkbox" name="options[{{ $index }}][is_correct]" value="1" @checked($option->is_correct)> Correct</label></div>
                                                    </div>
                                                @endforeach
                                            </div>
                                            <button class="secondary" type="button" data-add-edit-option>Add option</button>
                                            <button type="submit">Save question</button>
                                        </form>
                                    </details>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        <form class="card form-stack" method="post" action="{{ route('alignex.admin.questions.store') }}" id="question-form">
            @csrf
            <h2>Create an approved question</h2>
            <label>Question bank
                <select name="question_bank_id" required>
                    <option value="">Choose a bank</option>
                    @foreach ($banks as $bank)
                        @if ($bank->status === 'active')
                            <option value="{{ $bank->id }}" @selected(old('question_bank_id') == $bank->id)>{{ $bank->name }} — {{ $bank->subject->name }}</option>
                        @endif
                    @endforeach
                </select>
            </label>
            <div class="field-grid">
                <label>Type
                    <select name="question_type" id="question-type">
                        @foreach (\AlignEx\Laravel\Models\Question::TYPES as $type)
                            <option value="{{ $type }}">{{ str_replace('_', ' ', ucfirst($type)) }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Marks<input name="marks" inputmode="decimal" pattern="\d+(\.\d{1,2})?" required value="{{ old('marks', '1.00') }}"></label>
            </div>
            <label>Question prompt<textarea name="prompt" maxlength="20000" required>{{ old('prompt') }}</textarea></label>
            <div>
                <div class="section-heading"><h3>Answer options</h3><button class="secondary" type="button" id="add-option">Add option</button></div>
                <p class="muted">Choose one correct answer for single-choice/true-false, or mark each correct answer for multiple-choice.</p>
                <div class="form-stack" id="question-options">
                    @for ($i = 0; $i < 2; $i++)
                        <div class="option-row" data-option-row>
                            <label>Option {{ $i + 1 }}<input name="options[{{ $i }}][text]" maxlength="10000" required></label>
                            <div class="correct-single"><label class="check-row"><input type="radio" name="correct_index" value="{{ $i }}" required> Correct</label></div>
                            <div class="correct-multiple" hidden><label class="check-row"><input type="checkbox" name="options[{{ $i }}][is_correct]" value="1"> Correct</label></div>
                        </div>
                    @endfor
                </div>
            </div>
            <button type="submit" @disabled($banks->where('status', 'active')->isEmpty())>Save question</button>
        </form>
    </section>

    <section class="grid grid-2 section">
        <div class="card">
            <h2>Exams and papers</h2>
            @if ($exams->isEmpty())
                <div class="empty">No exams yet. Create an exam to generate fixed candidate papers.</div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Exam</th><th>Window</th><th>Assigned</th><th>Package</th><th>Actions</th></tr></thead>
                        <tbody>
                        @foreach ($exams as $exam)
                            @php($latestPublication = $exam->publications->first())
                            <tr>
                                <td>{{ $exam->title }}<br><span class="muted">{{ $exam->questionBank?->name ?? 'Unavailable question bank' }}</span></td>
                                <td>{{ $exam->starts_at->setTimezone($exam->timezone)->format('M j, Y H:i') }} – {{ $exam->ends_at->setTimezone($exam->timezone)->format('H:i T') }}</td>
                                <td>{{ $exam->assignments->count() }}</td>
                                <td>
                                    @if ($latestPublication)
                                        <span class="pill {{ $latestPublication->status === 'accepted' ? 'success' : ($latestPublication->status === 'rejected' ? 'danger' : 'warning') }}">{{ $latestPublication->status }} · r{{ $latestPublication->revision }}</span>
                                    @else
                                        <span class="pill">draft</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="actions">
                                        <details>
                                            <summary>Edit exam</summary>
                                            <form class="form-stack compact-form" method="post" action="{{ route('alignex.admin.exams.update', $exam->id) }}">
                                                @csrf @method('PUT')
                                                <label>Title<input name="title" maxlength="255" required value="{{ $exam->title }}"></label>
                                                <label>Category
                                                    <select name="category">
                                                        @foreach (\AlignEx\Laravel\Models\Exam::CATEGORIES as $category)
                                                            <option value="{{ $category }}" @selected($exam->category === $category)>{{ ucfirst($category) }}</option>
                                                        @endforeach
                                                    </select>
                                                </label>
                                                <label>Timezone<input name="timezone" required value="{{ $exam->timezone }}"></label>
                                                <label>Starts at<input type="datetime-local" name="starts_at" required value="{{ $exam->starts_at->setTimezone($exam->timezone)->format('Y-m-d\\TH:i') }}"></label>
                                                <label>Ends at<input type="datetime-local" name="ends_at" required value="{{ $exam->ends_at->setTimezone($exam->timezone)->format('Y-m-d\\TH:i') }}"></label>
                                                <label>Duration (minutes)<input type="number" min="1" max="1440" name="duration_minutes" required value="{{ $exam->duration_minutes }}"></label>
                                                <label>Pass mark<input name="pass_mark" inputmode="decimal" pattern="\d+(\.\d{1,2})?" required value="{{ $exam->pass_mark }}"></label>
                                                <button type="submit">Save exam draft</button>
                                            </form>
                                        </details>
                                        @if (!$latestPublication || in_array($latestPublication->status, ['accepted', 'rejected'], true))
                                            <form method="post" action="{{ route('alignex.admin.exams.publish', $exam->id) }}">@csrf<button type="submit">{{ $latestPublication?->status === 'accepted' ? 'Publish new revision' : 'Publish package' }}</button></form>
                                        @endif
                                        @if ($latestPublication && in_array($latestPublication->status, ['pending', 'rejected'], true))
                                            <form method="post" action="{{ route('alignex.admin.publications.retry', $latestPublication->id) }}">@csrf<button class="secondary" type="submit">Retry exact snapshot</button></form>
                                        @endif
                                    </div>
                                    @if ($latestPublication && $latestPublication->status === 'accepted')
                                        @foreach ($exam->assignments as $assignment)
                                            @if ($assignment->candidate?->status === 'active')
                                                <form method="post" action="{{ route('alignex.admin.candidates.launch', [$exam->id, $assignment->candidate_id]) }}">
                                                    @csrf
                                                    <button class="secondary" type="submit">Launch {{ $assignment->candidate->candidate_number }}</button>
                                                </form>
                                            @else
                                                <span class="pill warning">Candidate unavailable</span>
                                            @endif
                                        @endforeach
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        <form class="card form-stack" method="post" action="{{ route('alignex.admin.exams.store') }}">
            @csrf
            <h2>Create an exam and generate papers</h2>
            <label>Question bank
                <select name="question_bank_id" required>
                    <option value="">Choose a bank</option>
                    @foreach ($banks as $bank)
                        @if ($bank->status === 'active')
                            <option value="{{ $bank->id }}" @selected(old('question_bank_id') == $bank->id)>{{ $bank->name }} — {{ $bank->questions_count }} questions</option>
                        @endif
                    @endforeach
                </select>
            </label>
            <label>Exam title<input name="title" maxlength="255" required value="{{ old('title') }}"></label>
            <div class="field-grid">
                <label>Category
                    <select name="category">
                        @foreach (\AlignEx\Laravel\Models\Exam::CATEGORIES as $category)
                            <option value="{{ $category }}">{{ ucfirst($category) }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Timezone<input name="timezone" required value="{{ old('timezone', config('app.timezone', 'UTC')) }}"></label>
                <label>Starts at<input type="datetime-local" name="starts_at" required value="{{ old('starts_at') }}"></label>
                <label>Ends at<input type="datetime-local" name="ends_at" required value="{{ old('ends_at') }}"></label>
                <label>Duration (minutes)<input type="number" min="1" max="1440" name="duration_minutes" required value="{{ old('duration_minutes', 60) }}"></label>
                <label>Pass mark<input name="pass_mark" inputmode="decimal" pattern="\d+(\.\d{1,2})?" required value="{{ old('pass_mark', '0.00') }}"></label>
            </div>
            <fieldset>
                <legend>Assign candidates</legend>
                @if ($candidates->isEmpty())
                    <div class="empty">Create candidates before assigning them to an exam.</div>
                @else
                    <div class="check-list">
                        @foreach ($candidates as $candidate)
                            <label class="check-row"><input type="checkbox" name="candidate_ids[]" value="{{ $candidate->id }}" @checked(in_array($candidate->id, (array) old('candidate_ids', []))) @disabled($candidate->status !== 'active')> {{ $candidate->first_name }} {{ $candidate->last_name }} ({{ $candidate->candidate_number }}){{ $candidate->status !== 'active' ? ' — archived' : '' }}</label>
                        @endforeach
                    </div>
                @endif
            </fieldset>
            <p class="muted">Each assigned candidate receives a fixed paper containing every approved question in the selected bank. Published content is immutable under the current API.</p>
            <button type="submit" @disabled($banks->where('status', 'active')->isEmpty() || $candidates->where('status', 'active')->isEmpty())>Create exam</button>
        </form>
    </section>

    <section class="section card">
        <h2>Published packages</h2>
        @if ($publications->isEmpty())
            <div class="empty">No exam packages have been published.</div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Exam</th><th>Revision</th><th>Hash</th><th>Status</th><th>Last check</th><th>Actions</th></tr></thead>
                    <tbody>
                    @foreach ($publications as $publication)
                        <tr>
                            <td>{{ $publication->exam?->title ?? 'Unavailable exam' }}</td>
                            <td>{{ $publication->revision }}</td>
                            <td><code>{{ \Illuminate\Support\Str::limit($publication->content_hash, 18) }}</code></td>
                            <td>{{ data_get($publication->response, 'status', $publication->status) }}</td>
                            <td>{{ $publication->updated_at->diffForHumans() }}</td>
                            <td>
                                <div class="actions">
                                    @if ($publication->status === 'accepted')
                                        <form method="post" action="{{ route('alignex.admin.publications.refresh', $publication->id) }}">@csrf<button class="secondary" type="submit">Refresh status</button></form>
                                    @endif
                                    @if (in_array($publication->status, ['pending', 'rejected'], true))
                                        <form method="post" action="{{ route('alignex.admin.publications.retry', $publication->id) }}">@csrf<button type="submit">Retry saved package</button></form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="section card">
        <h2>Result callback inbox</h2>
        @if ($resultEvents->isEmpty())
            <div class="empty">No result callbacks have been received.</div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Event</th><th>Received</th><th>ACK</th><th>Processing</th><th>Attempts</th></tr></thead>
                    <tbody>
                    @foreach ($resultEvents as $event)
                        <tr>
                            <td>{{ $event->event_type }}<br><code>{{ $event->event_id }}</code></td>
                            <td>{{ $event->received_at->diffForHumans() }}</td>
                            <td><span class="pill {{ $event->acknowledged_at ? 'success' : 'warning' }}">{{ $event->acknowledged_at ? 'Acknowledged' : 'Waiting' }}</span></td>
                            <td><span class="pill {{ $event->dispatched_at ? 'success' : ($event->last_processing_error ? 'danger' : 'warning') }}">{{ $event->dispatched_at ? 'Dispatched' : ($event->last_processing_error ? 'Needs retry' : 'Pending') }}</span></td>
                            <td>{{ $event->processing_attempts }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <p class="muted">Only event metadata is shown here; callback payloads and result scores stay in the server-side inbox.</p>
    </section>
@endsection

@push('alignex-scripts')
<script>
(() => {
    const typeSelect = document.getElementById('question-type');
    const options = document.getElementById('question-options');
    const addButton = document.getElementById('add-option');
    if (!typeSelect || !options || !addButton) return;

    const updateCorrectControls = () => {
        const multiple = typeSelect.value === 'multiple_choice';
        options.querySelectorAll('.correct-single').forEach((node) => {
            node.hidden = multiple;
            const input = node.querySelector('input');
            input.required = !multiple;
        });
        options.querySelectorAll('.correct-multiple').forEach((node) => {
            node.hidden = !multiple;
        });
    };
    const addOption = () => {
        const index = options.querySelectorAll('[data-option-row]').length;
        if (index >= 26) return;
        const row = document.createElement('div');
        row.className = 'option-row';
        row.setAttribute('data-option-row', '');
        row.innerHTML = `<label>Option ${index + 1}<input name="options[${index}][text]" maxlength="10000" required></label>
            <div class="correct-single"><label class="check-row"><input type="radio" name="correct_index" value="${index}" required> Correct</label></div>
            <div class="correct-multiple" hidden><label class="check-row"><input type="checkbox" name="options[${index}][is_correct]" value="1"> Correct</label></div>`;
        options.appendChild(row);
        updateCorrectControls();
    };

    typeSelect.addEventListener('change', updateCorrectControls);
    addButton.addEventListener('click', addOption);
    updateCorrectControls();
})();

(() => {
    document.querySelectorAll('.edit-question-form').forEach((form) => {
        const typeSelect = form.querySelector('[data-edit-question-type]');
        const options = form.querySelector('.edit-question-options');
        const addButton = form.querySelector('[data-add-edit-option]');
        if (!typeSelect || !options || !addButton) return;

        const updateCorrectControls = () => {
            const multiple = typeSelect.value === 'multiple_choice';
            options.querySelectorAll('.correct-single').forEach((node) => {
                node.hidden = multiple;
                node.querySelector('input').required = !multiple;
            });
            options.querySelectorAll('.correct-multiple').forEach((node) => {
                node.hidden = !multiple;
            });
        };
        const addOption = () => {
            const indexes = Array.from(options.querySelectorAll('[name^="options["]'))
                .map((input) => Number(input.name.match(/^options\[(\d+)\]/)?.[1]))
                .filter(Number.isFinite);
            const index = indexes.length ? Math.max(...indexes) + 1 : 0;
            if (index >= 26) return;

            const row = document.createElement('div');
            row.className = 'option-row';
            row.setAttribute('data-option-row', '');
            row.innerHTML = `<label>Option ${index + 1}<input name="options[${index}][text]" maxlength="10000" required></label>
                <div class="correct-single"><label class="check-row"><input type="radio" name="correct_index" value="${index}" required> Correct</label></div>
                <div class="correct-multiple" hidden><label class="check-row"><input type="checkbox" name="options[${index}][is_correct]" value="1"> Correct</label></div>`;
            options.appendChild(row);
            updateCorrectControls();
        };

        typeSelect.addEventListener('change', updateCorrectControls);
        addButton.addEventListener('click', addOption);
        updateCorrectControls();
    });
})();
</script>
@endpush
