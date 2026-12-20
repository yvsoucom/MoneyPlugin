<?php
/**
 * SPDX-FileCopyrightText: (c) 2025 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileCopyrightText: Institute of Future Science and Technology G.K., Tokyo
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

/*
 * Legacy MoneyPlugin routes are deliberately quarantined.
 *
 * This file must not register host-process routes, payment endpoints,
 * provider callbacks, or legacy controllers. A plugin-controlled boolean
 * such as moneyplugin.payments.enabled is not runtime attestation.
 *
 * A future isolated HTTP runtime must define a separate, reviewed route
 * surface after server identity, user delegation, database isolation,
 * payment signature verification, replay protection, and idempotent
 * settlement have been implemented and tested.
 */
