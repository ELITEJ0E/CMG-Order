{{ __('The Voucher ":name" has given out all :cap of its copies.', ['name' => $voucherName, 'cap' => $capTotal]) }}

{{ __('The Automation ":automation" left :count Members out: they got neither the Voucher nor its message.', ['automation' => $automationName, 'count' => $skipped]) }}

{{ __('Raise the Voucher\'s cap, or give the Automation another Voucher, to reach the next Members.') }}

{{ $url }}
