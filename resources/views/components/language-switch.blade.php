@php($switchToArabic = ! app()->isLocale('ar'))
<a class="baytak-language"
   href="{{ request()->fullUrlWithQuery(['lang' => $switchToArabic ? 'ar' : 'en']) }}"
   hreflang="{{ $switchToArabic ? 'ar' : 'en' }}"
   aria-label="{{ __($switchToArabic ? 'Change language to Arabic' : 'Change language to English') }}"
   title="{{ __('Language') }}">
    <i class="bi bi-translate" aria-hidden="true"></i>
</a>
