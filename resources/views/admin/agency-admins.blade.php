@extends('layouts.admin')

@push('styles')
<link rel="stylesheet" href="{{ asset('cssfiles/theme.css') }}">
<link rel="stylesheet" href="{{ asset('cssfiles/components/table.css') }}">
<link rel="stylesheet" href="{{ asset('cssfiles/components/form-system.css') }}">
<link rel="stylesheet" href="{{ asset('cssfiles/admin/admin-modules.css') }}">
<style>
/* Keep the invite modal's floating label clear of the select's selected text. */
#agency-invite-modal #agencyInviteForm .floating-group {
    position: relative;
    min-width: 0;
}
#agency-invite-modal #agencyInviteForm #agency-invite-searchable {
    position: relative;
    min-width: 0;
}
#agency-invite-modal #agencyInviteForm #agency-invite-agency-search {
    min-height: 60px;
    padding: 27px 42px 9px 12px;
    line-height: 1.35;
}
#agency-invite-modal #agencyInviteForm #agency-invite-searchable > label {
    top: 7px;
    left: 12px;
    z-index: 1;
    padding: 0 3px;
    background: #fff;
    line-height: 1.2;
}
#agency-invite-modal #agencyInviteForm #agency-invite-agency-options {
    max-height: 220px;
}

/* Let the custom searchable dropdown paint outside the modal's clipped edge. */
#agency-invite-modal .modal {
    overflow: visible;
}
#agency-invite-modal #agencyInviteForm,
#agency-invite-modal #agencyInviteForm .form-card {
    overflow: visible;
}
#agency-invite-modal #agency-invite-searchable {
    z-index: 20;
}
#agency-invite-modal #agency-invite-agency-options {
    z-index: 30;
}

.agency-admin-actions { display:flex; align-items:center; justify-content:flex-end; gap:5px; flex-wrap:nowrap; }
.agency-admin-actions form { margin:0; padding:0; }
.agency-admin-actions .admin-table-icon-action {
    display:inline-flex; align-items:center; justify-content:center;
    width:34px; min-width:34px; height:34px; min-height:34px;
    padding:0; gap:0; border-radius:8px; line-height:1;
}
.agency-admin-actions .admin-table-icon-action i { margin:0; font-size:15px; }
@media (max-width: 700px) { .agency-admin-actions { justify-content:flex-start; } }

.deactivation-reason-cell{min-width:230px;max-width:360px;white-space:normal;vertical-align:middle}
.deactivation-reason-cell .account-deactivation-details{display:flex;flex-direction:column;align-items:flex-start;gap:6px;margin:0;max-width:none;white-space:normal}
.deactivation-reason-cell .account-deactivation-reason{display:block;max-width:100%;color:var(--text-secondary,#64748b);font-size:12px;line-height:1.5;overflow-wrap:anywhere;white-space:normal}
.deactivation-reason-cell .account-deactivation-date{display:block;color:var(--text-muted,#8490a3);font-size:11px;line-height:1.4;white-space:normal}
.deactivation-reason-empty{color:var(--text-muted,#94a3b8)}
@media(max-width:768px){.deactivation-reason-cell{min-width:190px;max-width:260px}}
</style>


<style>
.account-deactivation-details{display:flex;flex-direction:column;align-items:flex-start;gap:6px;margin-top:9px;max-width:280px;white-space:normal}
.account-deactivation-reason{color:var(--text-secondary,#64748b);font-size:12px;line-height:1.45;overflow-wrap:anywhere;white-space:normal}
.account-deactivation-date{color:var(--text-muted,#8490a3);font-size:11px;line-height:1.4;white-space:normal}
</style>

{{-- Keep deactivation details consistently centered across all account-management tables. --}}
<style>
.deactivation-reason-cell { text-align: center !important; vertical-align: middle !important; }
.deactivation-reason-cell .account-deactivation-details {
    align-items: center !important;
    justify-content: center !important;
    margin-inline: auto !important;
    text-align: center !important;
}
.deactivation-reason-cell .account-deactivation-reason,
.deactivation-reason-cell .account-deactivation-date {
    text-align: center !important;
}
</style>

@endpush

@section('title', 'KNOWURLOCAL | Agency Admin Management')
@section('page-title', 'Agency Admin Management')
@section('page-subtitle', 'Manage agency administrators and invitations')

@section('content')
<div class="admin-page agency-admin-page">
    @if($errors->any())
        <script>window.__AGENCY_ADMIN_VALIDATION_ERROR__ = @json($errors->first());</script>
    @endif

    @include('admin.components.status-tabs', [
        'ariaLabel' => 'Agency administrator status',
        'tabs' => [
            ['href' => route('admin.agency-admins', array_merge(request()->except(['page', 'status']), ['status' => 'active']), false), 'label' => 'Active', 'icon' => 'ph-user-check', 'count' => $activeCount, 'active' => $status === 'active'],
            ['href' => route('admin.agency-admins', array_merge(request()->except(['page', 'status']), ['status' => 'pending']), false), 'label' => 'Pending', 'icon' => 'ph-user-plus', 'count' => $pendingCount, 'active' => $status === 'pending'],
            ['href' => route('admin.agency-admins', array_merge(request()->except(['page', 'status']), ['status' => 'deactivated']), false), 'label' => 'Deactivated', 'icon' => 'ph-user-minus', 'count' => $deactivatedCount, 'active' => $status === 'deactivated'],
        ],
    ])

    <section class="support-filter-toolbar admin-filter-toolbar" aria-label="Agency administrator filters">
        <form method="GET" action="{{ route('admin.agency-admins') }}" class="support-filter-form">
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="support-filter-field support-search-field">
                <label for="agency-admin-search" class="sr-only">Search agency administrators</label>
                <i class="ph-light ph-magnifying-glass" aria-hidden="true"></i>
                <input type="search" id="agency-admin-search" name="search" placeholder="Search name, email, or agency..." value="{{ request('search') }}" autocomplete="off">
            </div>
            <button type="submit" class="support-filter-submit admin-icon-button" aria-label="Apply filters" title="Apply filters"><i class="ph-light ph-sliders-horizontal" aria-hidden="true"></i><span class="sr-only">Filter</span></button>
            <button type="button" class="add-agencybtn admin-add-action" onclick="openAgencyInviteModal()" aria-label="Invite agency administrator" title="Invite agency administrator" @disabled($agencies->isEmpty())><i class="ph-light ph-user-plus" aria-hidden="true"></i><span class="sr-only">Invite agency administrator</span></button>
        </form>
    </section>

    @include('admin.components.list-result-meta', ['count' => $status === 'pending' ? $pendingInvites->total() : $agencyAdmins->total(), 'label' => $status === 'pending' ? 'invitation' : 'agency administrator'])

    @if($status === 'pending')
    <section class="agency-admin-table-section">
        <div class="admin-section-heading"><div><h3>Pending invitations</h3><p class="aa-muted">Unexpired invitations waiting for the representative to complete registration.</p></div></div>
        <div class="table-wrapper aa-table-wrap">
            <table class="table">
                <thead><tr><th>Invited email</th><th>Agency</th><th>Sent by</th><th>Expires</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($pendingInvites as $invite)
                    <tr>
                        <td><div class="actor-cell"><span class="actor-name">{{ $invite->email }}</span></div></td>
                        <td>{{ $invite->agency?->agency_name ?? 'Agency unavailable' }}</td>
                        <td>{{ $invite->creator?->email ?? 'System administrator' }}</td>
                        <td>{{ $invite->expires_at->format('M j, Y g:i A') }}</td>
                        <td><span class="badge pending">Pending</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">No pending Agency Admin invitations match your search.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.components.table-pagination', ['paginator' => $pendingInvites, 'label' => 'invitations'])
    </section>
    @else
    <section class="agency-admin-table-section">
        <div class="table-wrapper aa-table-wrap">
            <table class="table">
                <thead><tr><th>Administrator</th><th>Agency</th><th>Email</th><th>Account Status</th>@if($status === 'deactivated')<th>Deactivation Reason</th>@endif<th>Actions</th></tr></thead>
                <tbody>
                @forelse($agencyAdmins as $admin)
                    <tr class="agency-admin-row" data-name="{{ trim(($admin->first_name ?? '').' '.($admin->last_name ?? '')) ?: $admin->name }}">
                        <td><div class="actor-cell"><span class="actor-name">{{ trim(($admin->first_name ?? '').' '.($admin->last_name ?? '')) ?: $admin->name }}</span></div></td>
                        <td>{{ $admin->agency?->agency_name ?? 'Agency unavailable' }}</td>
                        <td>{{ $admin->email }}</td>
                        <td>
                            <span class="badge {{ $admin->status ?? 'active' }}">{{ ucfirst($admin->status ?? 'active') }}</span>
                        </td>
                        @if($status === 'deactivated')
                        <td class="deactivation-reason-cell">
                            @if(($admin->status ?? 'active') === 'deactivated')
                                <div class="account-deactivation-details">
                                    <span class="account-deactivation-reason">{{ $admin->deactivation_reason ?: 'No reason recorded.' }}</span>
                                    @if($admin->deactivated_at)
                                        <span class="account-deactivation-date">Deactivated {{ $admin->deactivated_at->format('M d, Y · g:i A') }}</span>
                                    @endif
                                </div>
                            @else
                                <span class="deactivation-reason-empty">—</span>
                            @endif
                        </td>
                        @endif
                        <td class="tablebtn agency-admin-actions">
                            @if(($admin->status ?? 'active') === 'active')
                                <form method="POST" action="{{ route('admin.agency-admins.deactivate', $admin->id) }}" class="agency-admin-lifecycle-form js-account-deactivation-form" data-verification-url="{{ route('admin.agency-admins.verify-lifecycle-password') }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn btn-danger deactivate-agency-admin-btn admin-table-icon-action" title="Deactivate" aria-label="Deactivate {{ $admin->email }}"><i class="ph-light ph-user-minus" aria-hidden="true"></i><span class="sr-only">Deactivate</span></button>
                                </form>
                            @else
                                {{-- Deactivated accounts can be reactivated or permanently deleted. --}}
                                <form method="POST" action="{{ route('admin.agency-admins.reactivate', $admin->id) }}" class="agency-admin-lifecycle-form">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn btn-primary reactivate-agency-admin-btn admin-table-icon-action" title="Reactivate" aria-label="Reactivate {{ $admin->email }}"><i class="ph-light ph-user-check" aria-hidden="true"></i><span class="sr-only">Reactivate</span></button>
                                </form>
                                @if(auth()->user()->role === 'superadmin')
                                    <form method="POST" action="{{ route('admin.agency-admins.permanently-delete', $admin->id) }}" class="agency-admin-lifecycle-form">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger delete-agency-admin-btn admin-table-icon-action" title="Delete Permanently" aria-label="Permanently delete {{ $admin->email }}"><i class="ph-light ph-trash" aria-hidden="true"></i><span class="sr-only">Delete Permanently</span></button>
                                    </form>
                                @endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $status === 'deactivated' ? 6 : 5 }}" class="empty">No {{ $status }} Agency Admin accounts match your search.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.components.table-pagination', ['paginator' => $agencyAdmins, 'label' => 'agency administrators'])
    </section>
    @endif
</div>

<div id="agency-invite-modal" class="back" aria-hidden="true">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="agency-invite-modal-title">
        <div class="modal-header admin-modal-header">
            <div class="admin-modal-heading"><div class="admin-modal-icon" aria-hidden="true"><i class="ph-light ph-user-plus"></i></div><div><span class="admin-modal-eyebrow">Administration</span><h2 id="agency-invite-modal-title">Invite Agency Admin</h2></div></div>
            <div class="modal-actions"><button type="submit" form="agencyInviteForm" class="btn-save" @disabled($agencies->isEmpty())>Send</button><button type="button" onclick="closeAgencyInviteModal()" class="btn-cancel">Cancel</button></div>
        </div>
        <form id="agencyInviteForm" method="POST" action="{{ route('admin.agency-admins.invite') }}">
            @csrf
            <div class="form-card">
                <div class="floating-group"><input id="agency-invite-email" type="email" name="email" value="{{ old('email') }}" maxlength="255" autocomplete="email" placeholder=" " required><label for="agency-invite-email">Official Email Address</label></div>
                <div class="floating-group searchable-select" id="agency-invite-searchable">
                    <input type="text" id="agency-invite-agency-search" class="searchable-select-input" placeholder=" " autocomplete="off" role="combobox" aria-expanded="false" aria-controls="agency-invite-agency-options" aria-autocomplete="list" required>
                    <label for="agency-invite-agency-search" class="searchable-select-label">Assign Agency</label>
                    <i class="ph-light ph-caret-down searchable-select-arrow" aria-hidden="true"></i>
                    <div id="agency-invite-agency-options" class="searchable-select-options" role="listbox"></div>
                    <select id="agency-invite-agency" name="agency_id" class="searchable-select-native" aria-hidden="true" tabindex="-1">
                        <option value="">Select an agency</option>
                        @foreach($agencies as $agency)
                            <option value="{{ $agency->id }}" data-abbr="{{ strtolower($agency->agency_abbreviation ?? '') }}" data-full-name="{{ $agency->agency_name }}" @selected((string) old('agency_id') === (string) $agency->id)>{{ $agency->agency_name }}{{ $agency->agency_abbreviation ? ' · '.$agency->agency_abbreviation : '' }}</option>
                        @endforeach
                    </select>
                </div>
                @if($agencies->isEmpty())<p>No active agencies are available. Add an agency before sending an invitation.</p>@endif
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function(){
 const modal=document.getElementById('agency-invite-modal'); const form=document.getElementById('agencyInviteForm'); let previousFocus=null;
 const agencySelect=document.getElementById('agency-invite-agency');
 const agencySearch=document.getElementById('agency-invite-agency-search');
 const agencyOptions=document.getElementById('agency-invite-agency-options');
 const agencyWrapper=document.getElementById('agency-invite-searchable');
 const verifyUrl=@json(route('admin.agency-admins.verify-lifecycle-password'));
 let agencyList=[];
 let agencyDropdownOpen=false;
 const buildAgencyList=function(){if(!agencySelect)return;agencyList=Array.from(agencySelect.options).filter(o=>o.value).map(o=>{const fullName=(o.dataset.fullName||o.textContent).trim();const abbreviation=(o.dataset.abbr||'').trim();return {value:o.value,fullName,abbreviation,searchText:(fullName+' '+abbreviation).toLowerCase()};});};
 const closeAgencyDropdown=function(){agencyDropdownOpen=false;agencyWrapper?.classList.remove('is-open');agencySearch?.setAttribute('aria-expanded','false');};
 const renderAgencyOptions=function(term=''){if(!agencyOptions)return;const normalized=term.toLowerCase().trim();const matches=agencyList.filter(a=>a.searchText.includes(normalized));agencyOptions.replaceChildren();if(!matches.length){const empty=document.createElement('div');empty.className='searchable-select-empty';empty.textContent='No matching agencies found.';agencyOptions.appendChild(empty);return;}matches.forEach(a=>{const option=document.createElement('button');option.type='button';option.className='searchable-select-option';option.setAttribute('role','option');option.setAttribute('aria-selected',agencySelect.value===a.value?'true':'false');option.dataset.value=a.value;option.textContent=a.fullName+(a.abbreviation?' ('+a.abbreviation.toUpperCase()+')':'');if(agencySelect.value===a.value)option.classList.add('is-selected');option.addEventListener('click',()=>{agencySelect.value=a.value;agencySearch.value=a.fullName+(a.abbreviation?' · '+a.abbreviation.toUpperCase():'');agencySearch.setCustomValidity('');closeAgencyDropdown();});agencyOptions.appendChild(option);});};
 const openAgencyDropdown=function(){if(!agencySearch||agencySearch.disabled)return;agencyDropdownOpen=true;agencyWrapper?.classList.add('is-open');agencySearch.setAttribute('aria-expanded','true');renderAgencyOptions(agencySearch.value===agencySelect.options[agencySelect.selectedIndex]?.textContent.trim()? '':agencySearch.value);};
 if(agencySearch&&agencySelect){buildAgencyList();const selected=agencySelect.selectedOptions[0];if(selected&&selected.value){const a=agencyList.find(x=>x.value===selected.value);agencySearch.value=a?a.fullName+(a.abbreviation?' · '+a.abbreviation.toUpperCase():''):selected.textContent.trim();}
 agencySearch.addEventListener('focus',()=>{agencySearch.select();openAgencyDropdown();});
 agencySearch.addEventListener('click',openAgencyDropdown);
 agencySearch.addEventListener('input',()=>{agencySelect.value='';agencySearch.setCustomValidity('Please select an agency from the results.');openAgencyDropdown();renderAgencyOptions(agencySearch.value);});
 agencySearch.addEventListener('keydown',e=>{if(e.key==='Escape'){closeAgencyDropdown();}else if(e.key==='Enter'&&agencyDropdownOpen){const first=agencyOptions.querySelector('.searchable-select-option');if(first){e.preventDefault();first.click();}}});
 document.addEventListener('click',e=>{if(agencyWrapper&&!agencyWrapper.contains(e.target))closeAgencyDropdown();});
 form?.addEventListener('submit',e=>{if(!agencySelect.value){e.preventDefault();agencySearch.setCustomValidity('Please select an agency from the results.');agencySearch.reportValidity();agencySearch.focus();}});
 }

  form?.addEventListener('submit',async function(e){
    if(form.dataset.passwordVerified==='true')return;
    e.preventDefault();
    if(form.dataset.inviteConfirming==='true')return;
    if(!agencySelect?.value){
      agencySearch?.setCustomValidity('Please select an agency from the results.');
      agencySearch?.reportValidity();
      agencySearch?.focus();
      return;
    }

    form.dataset.inviteConfirming='true';
    const email=form.querySelector('input[name="email"]')?.value.trim()||'this email address';
    const selectedAgency=agencySelect.selectedOptions[0];
    const agencyName=(selectedAgency?.dataset.fullName||selectedAgency?.textContent||'the selected agency').trim();
    // Match the existing NGA/NGO "Save changes?" confirmation:
    // shared confirmation modal, success styling, and a clear Send action.
    const confirmed=await window.showConfirmModal({
      title:'Confirm Agency Admin Invitation',
      text:`Make sure the email address and assigned agency are correct. You are inviting ${email} as the Agency Admin for ${agencyName}.`,
      icon:'✓',
      variant:'success',
      confirmText:'Send',
      cancelText:'Cancel'
    });

    if(!confirmed){
      form.dataset.inviteConfirming='false';
      return;
    }

    if(typeof window.requestAdminPasswordForForm!=='function'){
      form.dataset.inviteConfirming='false';
      window.showAlertModal({
        title:'Security verification unavailable',
        text:'Please refresh the page and try again.',
        variant:'danger',
        confirmText:'OK',
        showCancel:false
      });
      return;
    }

    window.requestAdminPasswordForForm({
      form,
      verificationUrl:verifyUrl,
      actionDescription:'invite',
      subject:`${email} for ${agencyName}`,
      onCancel:()=>{form.dataset.inviteConfirming='false';}
    });
  });

  window.openAgencyInviteModal=function(){if(!modal||!form)return;previousFocus=document.activeElement;modal.classList.remove('hidden');modal.style.display='flex';void modal.offsetWidth;modal.classList.add('active');modal.setAttribute('aria-hidden','false');const email=form.querySelector('input[name="email"]');if(email)email.focus();};
 window.closeAgencyInviteModal=function(){if(!modal)return;modal.classList.remove('active');modal.setAttribute('aria-hidden','true');window.setTimeout(function(){modal.style.display='none';modal.classList.add('hidden');if(previousFocus&&previousFocus.focus)previousFocus.focus();},200);}; 
 const validationMessage=window.__AGENCY_ADMIN_VALIDATION_ERROR__;
 window.__AGENCY_ADMIN_VALIDATION_ERROR__=null;
 if(validationMessage&&typeof window.showAlertModal==='function'){
   window.showAlertModal({
     title:'Invitation could not be sent',
     text:String(validationMessage),
     icon:'ph-light ph-warning-circle',
     variant:'danger',
     confirmText:'OK',
     showCancel:false,
     onConfirm:()=>{
       window.closeAlertModal();
       @if($errors->any() && old('email'))
         window.openAgencyInviteModal();
       @endif
     }
   });
 }

 if(modal){document.addEventListener('keydown',function(e){if(e.key==='Escape'&&modal.classList.contains('active'))window.closeAgencyInviteModal();});}
})();
</script>
<script src="{{ asset('jsfiles/admin/admin-password-confirmation.js') }}?v={{ filemtime(public_path('jsfiles/admin/admin-password-confirmation.js')) }}"></script>
<script src="{{ asset('jsfiles/admin/account-deactivation.js') }}?v={{ hash_file('sha256', public_path('jsfiles/admin/account-deactivation.js')) }}"></script>
<script>
document.addEventListener('submit', function(e) {
    const form = e.target.closest('form.agency-admin-lifecycle-form');
    if (!form) return;
    e.preventDefault();
    if (form.dataset.confirming === 'true') return;
    form.dataset.confirming = 'true';

    const deactivate = form.querySelector('.deactivate-agency-admin-btn');
    const reactivate = form.querySelector('.reactivate-agency-admin-btn');
    const permanentlyDelete = form.querySelector('.delete-agency-admin-btn');
    const name = form.closest('.agency-admin-row')?.dataset.name || 'this Agency Admin';
    const config = deactivate
        ? {title:'Deactivate Agency Admin', text:`Are you sure you want to deactivate ${name}? The account can be reactivated later.`, icon:'!', variant:'danger', confirmText:'Deactivate', verb:'deactivate'}
        : reactivate
        ? {title:'Reactivate Agency Admin', text:`Are you sure you want to reactivate ${name}? This restores the account's active status.`, icon:'✓', variant:'success', confirmText:'Reactivate', verb:'reactivate'}
        : permanentlyDelete
        ? {title:'Delete Agency Admin Permanently', text:`This permanently deletes ${name}'s account and cannot be undone. Are you sure you want to continue?`, icon:'!', variant:'danger', confirmText:'Delete Permanently', verb:'permanently delete'}
        : null;

    if (!config) {
        form.dataset.confirming = 'false';
        return;
    }

    window.showAlertModal({
        ...config,
        showCancel:true,
        onCancel:()=>{form.dataset.confirming='false'; form.dataset.passwordCancelled='true';},
        onConfirm:()=>{
            window.closeAlertModal(true);
            const csrf = form.querySelector('input[name="_token"]')?.value || document.querySelector('meta[name="csrf-token"]')?.content || '';
            window.showAlertModal({
                title:'Administrative security verification',
                text:`Confirm your identity before you ${config.verb} ${name}.`,
                icon:'ph-light ph-shield-check',
                variant:'info',
                input:{type:'password',label:'Confirm your administrator password',placeholder:'Enter your current account password',required:true,maxLength:255,validationMessage:'Your administrator password is required.'},
                confirmText:'Verify and continue',
                cancelText:'Cancel',
                showCancel:true,
                allowCancelDuringLoading:true,
                onCancel:()=>{form.dataset.confirming='false';form.dataset.passwordCancelled='true';},
                onConfirm:async password=>{
                    form.dataset.passwordCancelled='false';
                    const response=await fetch(@json(route('admin.agency-admins.verify-lifecycle-password')),{
                        method:'POST',credentials:'same-origin',
                        headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},
                        body:JSON.stringify({password})
                    });
                    const payload=await response.json().catch(()=>({}));
                    if(form.dataset.passwordCancelled==='true')return;
                    if(!response.ok||payload.verified!==true)throw new Error(payload.message||'Password verification failed.');
                    let field=form.querySelector('input[name="current_password"]');
                    if(!field){field=document.createElement('input');field.type='hidden';field.name='current_password';form.appendChild(field);}
                    field.value=password;
                    window.closeAlertModal(true);
                    form.submit();
                }
            });
        }
    });
});
</script>
@endpush

