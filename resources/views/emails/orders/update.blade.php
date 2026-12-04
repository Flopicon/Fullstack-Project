<x-mail::message>
# {{ $details['title'] }}

Hello {{ $details['customer_name'] }},

{{ $details['message'] }}

<x-mail::panel>
**Order:** #{{ $details['order_id'] }}

**Total:** ${{ $details['total_amount'] }}

**Payment method:** {{ $details['payment_method'] }}

**Order status:** {{ $details['order_status'] }}

**Payment status:** {{ $details['payment_status'] }}
</x-mail::panel>

@if (!empty($details['instructions']))
{{ $details['instructions'] }}
@endif

Thank you for shopping with Prettier!

Best regards,  
The Prettier Team
</x-mail::message>