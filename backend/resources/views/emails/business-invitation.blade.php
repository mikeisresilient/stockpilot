<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>StockPilot Business Invitation</title>
</head>
<body style="
    margin: 0;
    padding: 40px 16px;
    background-color: #f4f6f8;
    font-family: Arial, Helvetica, sans-serif;
    color: #1f2937;
">
    <div style="
        max-width: 560px;
        margin: 0 auto;
        background-color: #ffffff;
        border-radius: 12px;
        overflow: hidden;
        border: 1px solid #e5e7eb;
    ">
        <div style="
            padding: 28px 32px;
            background-color: #172554;
            color: #ffffff;
        ">
            <h1 style="
                margin: 0;
                font-size: 25px;
                font-weight: 700;
                letter-spacing: -0.5px;
            ">
                StockPilot
            </h1>

            <p style="
                margin: 8px 0 0;
                color: #cbd5e1;
                font-size: 13px;
            ">
                Inventory and business management
            </p>
        </div>

        <div style="padding: 36px 32px;">
            <h2 style="
                margin: 0 0 18px;
                font-size: 23px;
                line-height: 1.4;
                color: #111827;
            ">
                You're invited!
            </h2>

            <p style="font-size: 15px; line-height: 1.8;">
                Hello,
            </p>

            <p style="font-size: 15px; line-height: 1.8;">
                <strong>{{ $inviterName }}</strong>
                has invited you to join
                <strong>{{ $businessName }}</strong>
                on StockPilot.
            </p>

            <div style="
                margin: 24px 0;
                padding: 18px;
                background-color: #f8fafc;
                border: 1px solid #e2e8f0;
                border-radius: 8px;
            ">
                <p style="
                    margin: 0 0 8px;
                    color: #64748b;
                    font-size: 12px;
                    text-transform: uppercase;
                    letter-spacing: 0.5px;
                ">
                    Your assigned role
                </p>

                <p style="
                    margin: 0;
                    font-size: 17px;
                    font-weight: 700;
                    color: #172554;
                ">
                    {{ $roleName }}
                </p>
            </div>

            <p style="font-size: 15px; line-height: 1.8;">
                Accept your invitation using the button below to join
                the business and access your assigned workspace.
            </p>

            <div style="margin: 30px 0; text-align: center;">
                <a
                    href="{{ $acceptUrl }}"
                    style="
                        display: inline-block;
                        padding: 15px 30px;
                        background-color: #2563eb;
                        color: #ffffff;
                        text-decoration: none;
                        font-size: 15px;
                        font-weight: 700;
                        border-radius: 8px;
                    "
                >
                    Accept Invitation
                </a>
            </div>

            <p style="
                color: #64748b;
                font-size: 13px;
                line-height: 1.7;
            ">
                This invitation expires on:
                <strong>{{ $expiresAtLabel }}</strong>.
            </p>

            <p style="
                color: #64748b;
                font-size: 13px;
                line-height: 1.7;
            ">
                This invitation is intended only for its recipient.
                Please don't share the acceptance link with anyone else.
            </p>

            <p style="
                margin-top: 28px;
                font-size: 14px;
                line-height: 1.7;
            ">
                Welcome aboard,<br>
                <strong>The StockPilot Team</strong>
            </p>
        </div>

        <div style="
            padding: 20px 32px;
            background-color: #f8fafc;
            border-top: 1px solid #e5e7eb;
            text-align: center;
        ">
            <p style="
                margin: 0;
                color: #94a3b8;
                font-size: 12px;
            ">
                © {{ date('Y') }} StockPilot. All rights reserved.
            </p>
        </div>
    </div>
</body>
</html>