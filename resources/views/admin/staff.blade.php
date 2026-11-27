@extends('layouts.app')

@section('title', 'Staff')
@section('eyebrow', 'TEAM ACCESS')
@section('heading', 'Sales staff')
@section('description', 'Maintain employee contact details and assign each person to multiple restaurants or shops.')

@section('content')
    <div class="catalog-admin-grid management-page">
        <section class="panel product-create-panel">
            <div class="panel-heading"><div><h2>Add a staff member</h2><p>Staff only see orders, returns and recoveries for assigned outlets.</p></div><span class="panel-tag">SALES ACCESS</span></div>
            @if ($customers->isEmpty())
                <div class="notice notice-error staff-notice">Add a restaurant or shop account before creating assigned staff.</div>
            @else
                <form method="POST" action="{{ route('admin.staff.store') }}" class="form-stack">
                    @csrf
                    <label>Staff name<input name="name" value="{{ old('name') }}" required maxlength="120" placeholder="e.g. Ali Khan"></label>
                    <label>Login email<input type="email" name="email" value="{{ old('email') }}" required maxlength="255" placeholder="ali@example.com"></label>
                    <label>Phone number<input name="phone" value="{{ old('phone') }}" maxlength="40" placeholder="+92 300 1234567"></label>
                    <label>Address<input name="address" value="{{ old('address') }}" maxlength="255" placeholder="Employee address"></label>
                    <label>Temporary password<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
                    <label>Confirm password<input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></label>
                    <fieldset class="staff-outlet-selector">
                        <legend>Assign restaurants / shops</legend>
                        <div class="staff-outlet-choice-grid">
                            @foreach ($customers as $customer)
                                <label class="staff-outlet-choice">
                                    <input type="checkbox" name="customer_ids[]" value="{{ $customer->id }}" @checked(in_array($customer->id, array_map('intval', (array) old('customer_ids', [])), true))>
                                    <span><strong>{{ $customer->name }}</strong><small>{{ ucfirst($customer->customer_type) }}</small></span>
                                </label>
                            @endforeach
                        </div>
                        <small>Click every outlet this employee should manage. Select as many as needed; no Ctrl key required.</small>
                    </fieldset>
                    <button class="button button-primary button-wide" type="submit">Create sales login</button>
                </form>
            @endif
        </section>

        <section class="panel product-list-panel">
            <div class="panel-heading"><div><h2>Sales team</h2><p>{{ $staff->count() }} assigned staff accounts</p></div><span class="panel-tag">STAFF</span></div>
            @if ($staff->isEmpty())
                <div class="empty-state"><strong>No sales staff yet</strong><p>Create a login and connect it to an outlet.</p></div>
            @else
                <div class="staff-list">
                    @foreach ($staff as $member)
                        @php($editingMember = (int) old('edit_staff_id') === $member->id)
                        @php($editOutletIds = $editingMember ? array_map('intval', (array) old('customer_ids', [])) : $member->customers->modelKeys())
                        <article class="staff-card" id="staff-{{ $member->id }}">
                            <div class="staff-card-heading">
                                <span class="catalog-product-icon">{{ strtoupper(substr($member->name, 0, 1)) }}</span>
                                <div class="staff-main">
                                    <strong>{{ $member->employee_code }} · {{ $member->name }}</strong>
                                    <small>{{ $member->email }} · {{ $member->phone ?: 'No phone' }}</small>
                                </div>
                                <span class="status-pill {{ $member->is_active ? 'status-completed' : 'status-cancelled' }}">{{ $member->is_active ? 'Active' : 'Inactive' }}</span>
                            </div>
                            <div class="staff-outlets">
                                <span>Assigned outlets</span>
                                <strong>{{ $member->customers->pluck('name')->join(', ') ?: 'No outlet assigned' }}</strong>
                            </div>
                            <div class="management-actions">
                                <details class="management-edit" @if ($editingMember) open @endif>
                                    <summary class="button button-secondary">Edit staff</summary>
                                    <form method="POST" action="{{ route('admin.staff.assignment.update', $member) }}" class="management-edit-form">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="edit_staff_id" value="{{ $member->id }}">
                                        <div class="form-grid">
                                            <label>Name<input name="name" value="{{ $editingMember ? old('name', $member->name) : $member->name }}" required maxlength="120"></label>
                                            <label>Email<input type="email" name="email" value="{{ $editingMember ? old('email', $member->email) : $member->email }}" required maxlength="255"></label>
                                            <label>Phone<input name="phone" value="{{ $editingMember ? old('phone', $member->phone) : $member->phone }}" maxlength="40"></label>
                                            <label>Address<input name="address" value="{{ $editingMember ? old('address', $member->address) : $member->address }}" maxlength="255"></label>
                                            <label>Status<select name="is_active" required><option value="1" @selected((string) ($editingMember ? old('is_active', (int) $member->is_active) : (int) $member->is_active) === '1')>Active</option><option value="0" @selected((string) ($editingMember ? old('is_active', (int) $member->is_active) : (int) $member->is_active) === '0')>Inactive</option></select></label>
                                            <label>New password <span class="optional">(optional)</span><input type="password" name="password" minlength="8" autocomplete="new-password"></label>
                                            <label>Confirm new password<input type="password" name="password_confirmation" minlength="8" autocomplete="new-password"></label>
                                        </div>
                                        <fieldset class="staff-outlet-selector">
                                            <legend>Assigned restaurants / shops</legend>
                                            <div class="staff-outlet-choice-grid">
                                                @foreach ($customers as $customer)
                                                    <label class="staff-outlet-choice">
                                                        <input type="checkbox" name="customer_ids[]" value="{{ $customer->id }}" @checked(in_array($customer->id, $editOutletIds, true))>
                                                        <span><strong>{{ $customer->name }}</strong><small>{{ ucfirst($customer->customer_type) }}</small></span>
                                                    </label>
                                                @endforeach
                                            </div>
                                            <small>Click every outlet this employee should manage. Select as many as needed; no Ctrl key required.</small>
                                        </fieldset>
                                        <button class="button button-primary" type="submit">Save employee</button>
                                    </form>
                                </details>
                                <form method="POST" action="{{ route('admin.staff.destroy', $member) }}" data-confirm="{{ 'Delete the staff account for '.$member->name.'? Employees with recorded activity cannot be permanently deleted.' }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="button button-danger" type="submit">Delete</button>
                                </form>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
@endsection
