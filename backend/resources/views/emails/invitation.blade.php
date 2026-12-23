<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>You have been invited to the iFixz workspace</title>
    <style>
        @media only screen and (max-width: 600px) {
            .shell { width: 100% !important; }
            .pad { padding-left: 24px !important; padding-right: 24px !important; }
        }
        a { color: #005073; }
    </style>
</head>
<body style="margin:0; padding:0; background-color:#eef1f6; -webkit-text-size-adjust:100%;">
    {{-- Inbox preview text, hidden in the message body. --}}
    <div style="display:none; max-height:0; overflow:hidden; mso-hide:all; font-size:1px; line-height:1px; color:#eef1f6;">
        Set your password to start using the iFixz workspace. The link works once and expires in 72 hours.
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#eef1f6;">
        <tr>
            <td align="center" style="padding:40px 16px;">
                <!--[if mso]><table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
                <table role="presentation" class="shell" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; max-width:560px;">

                    {{-- Brand --}}
                    <tr>
                        <td class="pad" style="padding:0 40px 24px 40px;">
                            @if ($logoUrl)
                                <img src="{{ $logoUrl }}" width="120" alt="iFixz" style="display:block; height:auto; border:0; max-width:120px;">
                            @else
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                    <tr>
                                        <td width="32" height="32" align="center" valign="middle" style="width:32px; height:32px; background-color:#005073; border-radius:8px; font-family:Inter, 'Segoe UI', Helvetica, Arial, sans-serif; font-size:14px; font-weight:700; line-height:32px; color:#ffffff;">iF</td>
                                        <td style="padding-left:10px; font-family:Inter, 'Segoe UI', Helvetica, Arial, sans-serif; font-size:18px; font-weight:700; letter-spacing:-0.2px; color:#17202e;">iFixz</td>
                                    </tr>
                                </table>
                            @endif
                        </td>
                    </tr>

                    {{-- Card --}}
                    <tr>
                        <td style="background-color:#ffffff; border:1px solid #e1e6ee; border-radius:12px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td style="height:4px; line-height:4px; font-size:0; background-color:#005073; border-radius:12px 12px 0 0;">&nbsp;</td>
                                </tr>
                                <tr>
                                    <td class="pad" style="padding:36px 40px 8px 40px; font-family:Inter, 'Segoe UI', Helvetica, Arial, sans-serif;">
                                        <p style="margin:0 0 8px 0; font-size:12px; font-weight:600; letter-spacing:0.6px; text-transform:uppercase; color:#005073;">Workspace invitation</p>
                                        <h1 style="margin:0 0 16px 0; font-size:24px; line-height:32px; font-weight:700; letter-spacing:-0.3px; color:#17202e;">You have been invited to the iFixz workspace</h1>
                                        <p style="margin:0 0 16px 0; font-size:15px; line-height:24px; color:#3a4556;">Hello {{ $name }},</p>
                                        <p style="margin:0 0 24px 0; font-size:15px; line-height:24px; color:#3a4556;">An iFixz administrator created an account for you. Set a password to activate it, then sign in to track orders, files and approvals for your team.</p>
                                    </td>
                                </tr>

                                {{-- Account details --}}
                                <tr>
                                    <td class="pad" style="padding:0 40px 28px 40px;">
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f2f5f9; border-radius:8px;">
                                            <tr>
                                                <td style="padding:16px 20px; font-family:Inter, 'Segoe UI', Helvetica, Arial, sans-serif; font-size:13px; line-height:20px;">
                                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                                        <tr>
                                                            <td width="96" style="padding:2px 0; color:#667385;">Email</td>
                                                            <td style="padding:2px 0; color:#17202e; font-weight:600; word-break:break-all;">{{ $email }}</td>
                                                        </tr>
                                                        @if ($department)
                                                            <tr>
                                                                <td width="96" style="padding:2px 0; color:#667385;">Department</td>
                                                                <td style="padding:2px 0; color:#17202e; font-weight:600;">{{ $department }}</td>
                                                            </tr>
                                                        @endif
                                                        @if ($role)
                                                            <tr>
                                                                <td width="96" style="padding:2px 0; color:#667385;">Role</td>
                                                                <td style="padding:2px 0; color:#17202e; font-weight:600;">{{ $role }}</td>
                                                            </tr>
                                                        @endif
                                                    </table>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>

                                {{-- Action --}}
                                <tr>
                                    <td class="pad" style="padding:0 40px 28px 40px;">
                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                            <tr>
                                                <td align="center" style="background-color:#005073; border-radius:8px;">
                                                    <a href="{{ $url }}" target="_blank" style="display:inline-block; padding:13px 28px; font-family:Inter, 'Segoe UI', Helvetica, Arial, sans-serif; font-size:15px; font-weight:600; line-height:20px; color:#ffffff; text-decoration:none; border-radius:8px;">Accept invitation</a>
                                                </td>
                                            </tr>
                                        </table>
                                        <p style="margin:16px 0 0 0; font-family:Inter, 'Segoe UI', Helvetica, Arial, sans-serif; font-size:13px; line-height:20px; color:#667385;">This link works once and expires in 72 hours.</p>
                                    </td>
                                </tr>

                                {{-- Fallback link --}}
                                <tr>
                                    <td class="pad" style="padding:20px 40px 32px 40px; border-top:1px solid #eaedf3; font-family:Inter, 'Segoe UI', Helvetica, Arial, sans-serif; font-size:12px; line-height:18px; color:#667385;">
                                        If the button does not open, paste this address into your browser:<br>
                                        <a href="{{ $url }}" target="_blank" style="color:#005073; word-break:break-all;">{{ $url }}</a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Footer --}}
                    <tr>
                        <td class="pad" style="padding:24px 40px 0 40px; font-family:Inter, 'Segoe UI', Helvetica, Arial, sans-serif; font-size:12px; line-height:18px; color:#667385;">
                            You received this because an iFixz administrator added this address to the workspace. If you were not expecting it, you can ignore this email and no account will be activated.
                            <br><br>
                            &copy; {{ date('Y') }} iFixz Enterprise Co.
                        </td>
                    </tr>
                </table>
                <!--[if mso]></td></tr></table><![endif]-->
            </td>
        </tr>
    </table>
</body>
</html>
