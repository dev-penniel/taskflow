<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $payload['title'] ?? config('app.name') }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f2fb;font-family:'Instrument Sans',Arial,Helvetica,sans-serif;color:#27272a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f4f2fb;padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background-color:#ffffff;border-radius:20px;overflow:hidden;border:1px solid #e9e4ff;">
                    <tr>
                        <td style="background:linear-gradient(135deg,#6841e9,#7a57f7);padding:24px 32px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td style="font-size:18px;font-weight:700;color:#ffffff;letter-spacing:-0.02em;">
                                        {{ config('app.name', 'TaskFlow') }}
                                    </td>
                                    <td align="right" style="font-size:10px;font-weight:700;letter-spacing:0.16em;text-transform:uppercase;color:#d6ccff;">
                                        {{ __('Workspace update') }}
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:32px;">
                            @if (! empty($payload['business_name']) || ! empty($payload['project_name']) || ! empty($payload['board_name']))
                                <p style="margin:0 0 8px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#7a57f7;">
                                    {{ collect([$payload['business_name'] ?? null, $payload['project_name'] ?? null, $payload['board_name'] ?? null])->filter()->implode(' / ') }}
                                </p>
                            @endif

                            <h1 style="margin:0;font-size:22px;line-height:1.3;font-weight:700;color:#18181b;letter-spacing:-0.02em;">
                                {{ $payload['title'] ?? __('TaskFlow notification') }}
                            </h1>

                            <p style="margin:16px 0 0;font-size:15px;line-height:1.7;color:#52525b;">
                                {{ $payload['body'] ?? '' }}
                            </p>

                            @if (! empty($payload['comment']))
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:20px;">
                                    <tr>
                                        <td style="background-color:#f8f6ff;border-left:3px solid #7a57f7;border-radius:0 12px 12px 0;padding:16px 18px;font-size:14px;line-height:1.7;color:#3f3f46;">
                                            {{ $payload['comment'] }}
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            @if (! empty($payload['due_date']))
                                <p style="margin:20px 0 0;font-size:13px;font-weight:600;color:#52525b;">
                                    {{ __('Due date: :date', ['date' => \Illuminate\Support\Carbon::parse($payload['due_date'])->format('M j, Y')]) }}
                                </p>
                            @endif

                            @if (! empty($payload['url']))
                                <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:28px;">
                                    <tr>
                                        <td style="border-radius:12px;background-color:#6841e9;">
                                            <a href="{{ $payload['url'] }}" style="display:inline-block;padding:13px 22px;font-size:14px;font-weight:700;color:#ffffff;text-decoration:none;">
                                                {{ __('Open in TaskFlow') }}
                                            </a>
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            <p style="margin:28px 0 0;font-size:12px;line-height:1.6;color:#a1a1aa;">
                                {{ __('You are receiving this because of your notification preferences. You can update them in your TaskFlow settings.') }}
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:20px 32px;background-color:#faf9ff;border-top:1px solid #f0edff;font-size:11px;color:#a1a1aa;">
                            &copy; {{ now()->year }} {{ config('app.name', 'TaskFlow') }}. {{ __('Made for teams in motion.') }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
