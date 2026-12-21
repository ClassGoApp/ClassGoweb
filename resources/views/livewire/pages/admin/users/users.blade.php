<main class="tb-main am-dispute-system am-user-system">
    <div class="row" >
        <div class="col-lg-12 col-md-12">
            <div class="tb-dhb-mainheading" >
                <h4> {{ __('general.all_users') .' ('. $users->total() .')'}}</h4>
                <div class="tb-sortby">
                    <form class="tb-themeform tb-displistform">
                        <fieldset>
                            <div class="tb-themeform__wrap">
                                <div class="tb-actionselect">
                                    <a href="javascript:void(0)" id="add_user_click" class="tb-btn add-new"
                                        data-bs-toggle="modal" data-bs-target="#tb-add-user">{{__('general.add_new_user')}}
                                        <i class="icon-plus"></i></a>
                                </div>
                            </div>      
                        </fieldset>
                    </form>
                </div>
            </div>
            
            <!-- Filtros debajo del botón -->
            <div class="tb-sortby" >
                <form class="tb-themeform tb-displistform">
                    <fieldset>
                        <div class="tb-themeform__wrap" style="overflow-x: auto;">
                            <div class="tb-actionselect" wire:ignore>
                                        <label class="tb-label">{{ __('general.email_verification') }}</label>
                                        <div class="tb-select">
                                            <select data-componentid="@this" class="filter-select2 form-control"
                                                data-searchable="false" data-hide_search_opt="true" data-live='true' id="verification"
                                                data-wiremodel="verification">
                                                <option value="">{{ __('All users') }}</option>
                                                <option value="verified" {{ $verification=='verified' ? 'selected' : '' }}>{{
                                                    __('Verified users') }}</option>
                                                <option value="unverified" {{ $verification=='unverified' ? 'selected' : ''
                                                    }}>{{ __('Non verified users') }}</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="tb-actionselect" wire:ignore>
                                        <label class="tb-label">{{ __('general.status') }}</label>
                                        <div class="tb-select">
                                            <select data-componentid="@this" class="filter-select2 form-control"
                                                data-searchable="false" data-hide_search_opt="true" data-live='true' id="filter_user"
                                                data-wiremodel="filterUser">
                                                <option value="">{{ __('All users') }}</option>
                                                <option value="active" {{ $filterUser=='active' ? 'selected' : '' }}>{{ __('Active') }}</option>
                                                <option value="inactive" {{ $filterUser=='inactive' ? 'selected' : '' }}>{{ __('Inactive') }}</option>
                                                <option value="deleted" {{ $filterUser=='deleted' ? 'selected' : '' }}>Eliminados</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="tb-actionselect" wire:ignore>
                                        <label class="tb-label">{{ __('admin/general.role') }}</label>
                                        <div class="tb-select">
                                            <select data-componentid="@this" class="filter-select2 form-control"
                                                data-searchable="false" data-hide_search_opt="true" data-live='true' id="roles" data-wiremodel="roles">
                                                <option value="">{{ __('All users') }}</option>
                                                <option value="student" {{ $roles=='student' || $role=='student' ? 'selected' : '' }}>{{$student_name }}</option>
                                                <option value="tutor" {{ $roles=='tutor' || $role=='tutor' ? 'selected' : '' }}>{{$tutor_name }}</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="tb-actionselect" wire:ignore>
                                        <label class="tb-label">{{ __('general.sort_order') }}</label>
                                        <div class="tb-select">
                                            <select data-componentid="@this" class="filter-select2 form-control"
                                                data-searchable="false" data-hide_search_opt="true" data-live='true' id="sort_by" data-wiremodel="sortby">
                                                <option value="asc" {{ $sortby=='asc' ? 'selected' : '' }}>{{ __('general.asc') }}</option>
                                                <option value="desc" {{ $sortby=='desc' ? 'selected' : '' }}>{{ __('general.desc') }}</option>
                                            </select>
                                        </div>
                                    </div>
                            <div class="form-group tb-inputicon tb-inputheight" style="min-width: 10rem;">
                                <i class="icon-search"></i>
                                <input type="text" class="form-control" wire:model.live.debounce.500ms="search"
                                    autocomplete="off" placeholder="{{ __('general.search') }}">
                            </div>
                        </div>      
                    </fieldset>
                </form>
            </div>
            <div class="am-disputelist_wrap" style="position: relative;">
                <div wire:loading wire:target="search,verification,filterUser,roles,sortby" 
                     style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); z-index: 999;">
                    <x-loader />
                </div>
                
                <div class="am-disputelist am-custom-scrollbar-y" 
                     wire:loading.class="tb-blur-loading" 
                     wire:target="search,verification,filterUser,roles,sortby">

                    @if( !$users->isEmpty() )
                    <table class="tb-table @if(setting('_general.table_responsive') == 'yes') tb-table-responsive @endif">
                        <thead> 
                            <tr>
                                <th>{{ __('#' )}}</th>
                                <th>{{ __('Name' )}}</th>
                                <th>{{ __('general.email' )}}</th>
                                <th>{{ __('general.created_date' )}}</th>
                                <th>{{__('admin/general.role')}}</th>
                                <th>{{ __('general.email_verification' )}}</th>
                                <th>{{__('general.status')}}</th>
                                <th>{{__('general.identity_verification')}}</th>
                                <th>{{__('general.actions')}}</th>
                            </tr>
                        </thead>
                        <tbody>
                          
                            @foreach($users as $single)
                            <tr>
                                <td data-label="{{ __('#' )}}"><span>{{ $single->id }}</span></td>
                                <td data-label="{{ __('Name' )}}">
                                    <div class="tb-varification_userinfo">
                                        
                                         

                                         <strong class="tb-adminhead__img">
                                         
                                          
                                         @if($single->profile && $single->profile->image)
                                            @if ( file_exists(public_path('storage/' . $single->profile->image)))
                                              <img src="{{ asset('storage/' . $single->profile->image) }}" alt="{{ $single->profile->image }}" />
                                            @else
                                                 <img src="{{ setting('_general.default_avatar_for_user') ? asset('storage/' . setting('_general.default_avatar_for_user')[0]['path']) : asset('images/placeholder.png') }}" alt="{{ $single->profile->image }}" />   
                                            @endif
                                        @endif
                                        </strong> 
                                        @if( $single->profile && $single->profile->full_name) 
                                         <span>{{ $single->profile->full_name }}</span> 
                                        @else
                                            <span>{{ $single->first_name . ' ' . $single->last_name }}</span>
                                        @endif
                                        
                                        @if($single->roles()->first()->name == 'tutor')
                                           @if($single->profile && $single->profile->slug)  
                                              <a href="{{ route('tutor',['slug' => $single->profile->slug]) }}" class="am-custom-tooltip">
                                                <span class="am-tooltip-text">
                                                    <span>{{ __('general.visit_profile') }}</span>
                                                </span>
                                                <i class="icon-external-link"></i>
                                             </a>
                                            @endif
                                        @endif
                                    </div>
                                </td>
                                <td data-label="{{ __('general.email' )}}"><span>{{ $single->email }}</span></td>
                                <td data-label="{{ __('general.created_date' )}}"><span style="min-width:8rem;">{{ $single->created_at->format('F d,
                                        Y')}}</span></td>
                                <td data-label="{{ __('admin/general.role') }}">
                                    {{ ucfirst( $single->roles()->first()->name ) }}
                                </td>
                                @php
                                    $verified_at = $single->email_verified_at ? "verified" : "non_verified";
                                    $content = $single->email_verified_at ? __('general.reject_account') : __('general.approve_this_account');
                                @endphp
                                <td @click="$wire.dispatch('showConfirm', { id : {{ $single->id }}, content: '{{ $content }}', type: '{{ $verified_at }}', action : 'verified-at-template' })" data-label="{{ __('general.verification') }}">
                                    <a href="javascript:;"
                                       class="tb-email-verifiedbtn tk-project-tag"
                                       @if (!$single->email_verified_at)
                                           disabled
                                       @endif>
                                        <i class="icon-mail"></i>
                                        {{ $single->email_verified_at ? "Verified" : "Non verified" }}
                                    </a>
                                </td>
                                <td @click="$wire.dispatch('showConfirm', { id : {{ $single->id }}, content: `{{ $single->status == 'active' ? __('general.disable_user') : __('general.enable_user') }}`, type: '{{ $single->status }}', action : 'update-status' })"
                                    data-label="{{__('general.status')}}">
                                    <em class="tk-project-tag {{  $single->status == 'active' ? 'tk-hourly-tag' : 'tk-fixed-tag' }}">{{
                                        $single->status}}</em>
                                </td>
                                <td data-label="{{__('general.identity_verification')}}">
                                    <div class="am-status-tag">
                                        <div class="am-status-tag">
                                            <em class="tk-project-tag {{  !empty($single->profile->verified_at) ? 'tk-hourly-tag' : 'tk-fixed-tag' }}">{{
                                                !empty($single->profile->verified_at) ? __('general.verified') : __('general.non_verified')}}</em>
                                        </div>
                                    </div>
                                </td>
                                <td  data-label="{{__('general.actions')}}">
                                    @if ($single->trashed())
                                    <div class="am-custom-tooltip">
                                        <span class="am-tooltip-text am-tooltip-textimp">
                                            <span>Restaurar usuario</span>
                                        </span>
                                        <i @click="$wire.dispatch('showConfirm', { id : {{ $single->id }}, content: '¿Restaurar este usuario?', action : 'restore-user' })" class="icon-rotate-ccw"></i>
                                    </div>
                                    @else
                                    <div class="am-custom-tooltip">
                                        <span class="am-tooltip-text am-tooltip-textimp">
                                            <span>{{__('general.remove_user')}}</span>
                                        </span>
                                        <i @click="$wire.dispatch('showConfirm', { id : {{ $single->id }}, content: '{{ __('general.delete_user') }}', action : 'delete-user' })" class="icon-trash-2"></i>
                                    </div> 
                                    <div class="am-custom-tooltip am-tooltip-textimp">
                                        <span class="am-tooltip-text">
                                            <span>{{ __('admin/general.impersonate_user') }}</span>
                                        </span>
                                        @if (!empty($single->email_verified_at))
                                        <i @click="$wire.dispatch('showConfirm', { id : {{ $single->id }}, action : 'impersonate-user' })" class="icon-eye"></i>
                                        @endif
                                    </div> 
                                    <div class="am-custom-tooltip am-tooltip-textimp">
                                        <span class="am-tooltip-text">
                                            <span>Anonimizar perfil</span>
                                        </span>
                                        <i @click="$wire.anonymizeProfile({{ $single->id }})" class="icon-user-x"></i>
                                    </div>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                    {{-- {{ $users->links('pagination.custom') }} --}}
                    @else
                        <x-no-record :image="asset('images/empty.png')"  :title="__('general.no_record_title')"/>
                    @endif



                </div>
            </div>
            
        </div>
        {{ $users->links('pagination.custom') }}
        <div wire:ignore.self class="modal fade tb-addonpopup" id="tb-add-user" aria-labelledby="tb_user_info_label"
            role="dialog" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg tb-modaldialog" role="document">
                <div class="modal-content">
                    <div class="tb-popuptitle">
                        <h5 id="tb_user_info_label">{{__('general.user_information')}}</h5>
                        <a href="javascript:void(0);" class="close"><i class="icon-x" data-bs-dismiss="modal"></i></a>
                    </div>
                    <div class="modal-body">
                        <form class="tb-themeform" wire:submit.prevent="addUser" id="add_user_form">
                            <fieldset>
                                <div class="form-group-wrap">
                                    <div class="form-group">
                                        <label class="tb-label">{{__('general.first_name')}}</label>
                                        <input type="text"
                                            class="form-control @error('form.first_name') tk-invalid @enderror"
                                            wire:model="form.first_name" placeholder="{{__('general.name_placeholder')}}"
                                            maxlength="100">
                                        @error('form.first_name')
                                        <div class="tk-errormsg">
                                            <span>{{$message}}</span>
                                        </div>
                                        @enderror
                                    </div>
                                    <div class="form-group">
                                        <label class="tb-label">{{__('general.last_name')}}</label>
                                        <input type="text"
                                            class="form-control @error('form.last_name') tk-invalid @enderror"
                                            wire:model="form.last_name"
                                            placeholder="{{__('general.lastname_placeholder')}}"
                                            maxlength="100">
                                        @error('form.last_name')
                                        <div class="tk-errormsg">
                                            <span>{{$message}}</span>
                                        </div>
                                        @enderror
                                    </div>
                                    <div class="form-group">
                                        <label class="tb-label">{{__('general.email')}}</label>
                                        <input type="text" class="form-control @error('form.email') tk-invalid @enderror"
                                            wire:model="form.email" placeholder="{{__('general.email_placeholder')}}">
                                        @error('form.email')
                                        <div class="tk-errormsg">
                                            <span>{{$message}}</span>
                                        </div>
                                        @enderror
                                    </div>
                                    <div class="form-group">
                                        <label class="tb-label">{{__('User role')}}</label>
                                        <div class="tk-error @error('form.userRole') tk-invalid @enderror">
                                            <div class="tb-select" wire:ignore>
                                                <select data-componentid="@this" class="am-select2 form-control"
                                                    data-searchable="false" data-parent="#tb-add-user" data-live='true'
                                                    id="user_role" data-wiremodel="form.userRole">
                                                    <option value="tutor">{{$tutor_name}}</option>
                                                    <option value="student">{{$student_name}}</option>
                                                </select>
                                            </div>
                                        </div>
                                        @error('form.userRole')
                                        <div class="tk-errormsg">
                                            <span>{{$message}}</span>
                                        </div>
                                        @enderror
                                    </div>
                                    <div class="form-group">
                                        <label class="tb-label">{{__('general.password')}}</label>
                                        <input type="password" wire:model="form.password"
                                            class="form-control @error('form.password') tk-invalid @enderror"
                                            placeholder="{{__('general.password_placeholder')}}">
                                        @error('form.password')
                                        <div class="tk-errormsg">
                                            <span>{{$message}}</span>
                                        </div>
                                        @enderror
                                    </div>
                                    <div class="form-group">
                                        <label class="tb-label">{{__('general.confirm_password')}}</label>
                                        <input type="password" wire:model="form.confirm_password"
                                            class="form-control @error('form.confirm_password') tk-invalid @enderror"
                                            placeholder="{{__('general.password_placeholder')}}">
                                        @error('form.confirm_password')
                                        <div class="tk-errormsg">
                                            <span>{{$message}}</span>
                                        </div>
                                        @enderror
                                    </div>
                                    <div class="form-group tb-formbtn">
                                        <button class="tb-btn" type="submit" wire:target="addUser"
                                            wire:loading.class="am-btn_disable">{{__('general.save_user')}}</button>
                                    </div>
                                </div>
                            </fieldset>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        /*
        Código antiguo que causaba el bucle/cascada de peticiones AJAX:
        function initFilterSelects() {
            $('.filter-select2').each(function() {
                const $select = $(this);
                if ($select.data('select2')) {
                    $select.select2('destroy');
                }
                $select.select2({ minimumResultsForSearch: -1, width: '100%' });
                $select.off('change').on('change', function() {
                    const wireModel = $(this).data('wiremodel');
                    const value = $(this).val();
                    @this.set(wireModel, value);
                });
            });
        }
        initFilterSelects();
        Livewire.hook('morph.updated', () => {
            initFilterSelects(); // <--- CAUSA DEL PROBLEMA: destruía select2 en cada update y disparaba @this.set() en bucle
        });
        */

        function initFilterSelects() {
            $('.filter-select2').each(function() {
                const $select = $(this);
                
                // Evitar reinstalar select2 si ya fue inicializado (los elementos están dentro de wire:ignore)
                if ($select.hasClass("select2-hidden-accessible")) {
                    return;
                }
                
                $select.select2({
                    minimumResultsForSearch: -1,
                    width: '100%'
                });
                
                // Escuchar eventos de Select2 al seleccionar o limpiar una opción
                $select.off('select2:select select2:clear').on('select2:select select2:clear', function(e) {
                    const wireModel = $(this).data('wiremodel');
                    const value = $(this).val();
                    @this.set(wireModel, value);
                });
            });
        }
        
        initFilterSelects();
    });
</script>
@endpush

@push('styles')
<style>
.tb-blur-loading {
    filter: blur(3px);
    pointer-events: none;
    transition: filter 0.3s ease;
}
.tb-dhb-mainheading{
    display:flex;
    justify-content: space-between;
    flex-wrap: nowrap;
}
.tk-pagination{
    padding: 10px 37px 0px !important;
}
.tb-db-dashboard_box_wrap{
  
    overflow: hidden!important;
 
}
.tb-db-dashboard_box,.tb-db-dashboard_box_wrap{
    height: 100%;
}
.tb-db-dashboard_box .tb-db-dashboard_box_wrap{
    height: 100%;
}
</style>
@endpush