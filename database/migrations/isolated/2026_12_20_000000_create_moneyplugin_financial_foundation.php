<?php

/**
 * MoneyPlugin-owned financial storage foundation.
 *
 * This migration belongs to the isolated MoneyPlugin runtime only. It MUST NOT
 * be loaded by the YVSOU Core Laravel application. It intentionally creates no
 * foreign keys to Core tables and stores Core user identifiers as opaque refs.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moneyplugin_accounts', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('core_user_id', 191);
            $table->string('account_code', 64);
            $table->char('currency', 3);
            $table->string('status', 24)->default('open');
            $table->timestamps();
            $table->unique(['core_user_id', 'account_code', 'currency'], 'mp_accounts_owner_code_currency_uq');
            $table->index(['core_user_id', 'status'], 'mp_accounts_owner_status_idx');
        });

        Schema::create('moneyplugin_ledger_transactions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('transaction_uuid')->unique();
            $table->string('core_user_id', 191);
            $table->string('idempotency_key', 191);
            $table->string('transaction_type', 48);
            $table->string('status', 24)->default('pending');
            $table->string('source_type', 48)->nullable();
            $table->string('source_reference', 191)->nullable();
            $table->string('description', 500)->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->unique(['core_user_id', 'idempotency_key'], 'mp_ledger_owner_idempotency_uq');
            $table->index(['core_user_id', 'created_at'], 'mp_ledger_owner_created_idx');
            $table->index(['source_type', 'source_reference'], 'mp_ledger_source_idx');
        });

        Schema::create('moneyplugin_ledger_entries', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('ledger_transaction_id');
            $table->unsignedBigInteger('account_id');
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->string('entry_side', 6);
            $table->timestamps();
            $table->index(['ledger_transaction_id', 'account_id'], 'mp_entries_tx_account_idx');
            $table->index(['account_id', 'currency', 'id'], 'mp_entries_account_currency_idx');
            $table->foreign('ledger_transaction_id', 'mp_entries_tx_fk')->references('id')->on('moneyplugin_ledger_transactions')->restrictOnDelete();
            $table->foreign('account_id', 'mp_entries_account_fk')->references('id')->on('moneyplugin_accounts')->restrictOnDelete();
        });

        Schema::create('moneyplugin_payment_orders', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('order_uuid')->unique();
            $table->string('core_user_id', 191)->nullable();
            $table->string('provider', 32);
            $table->string('provider_order_reference', 191)->nullable();
            $table->string('business_reference', 191)->unique();
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->string('status', 24)->default('pending');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['provider', 'provider_order_reference'], 'mp_orders_provider_ref_idx');
            $table->index(['core_user_id', 'created_at'], 'mp_orders_owner_created_idx');
        });

        Schema::create('moneyplugin_payment_events', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('provider', 32);
            $table->string('provider_event_id', 191);
            $table->string('event_type', 64);
            $table->string('payload_sha256', 64);
            $table->string('processing_status', 24)->default('received');
            $table->unsignedBigInteger('payment_order_id')->nullable();
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'provider_event_id'], 'mp_payment_events_provider_event_uq');
            $table->index(['processing_status', 'received_at'], 'mp_payment_events_status_idx');
            $table->foreign('payment_order_id', 'mp_payment_events_order_fk')->references('id')->on('moneyplugin_payment_orders')->restrictOnDelete();
        });

        Schema::create('moneyplugin_legacy_import_batches', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('batch_uuid')->unique();
            $table->string('source_system', 64);
            $table->string('source_database_fingerprint', 64)->nullable();
            $table->string('status', 24)->default('staged');
            $table->unsignedBigInteger('source_row_count')->default(0);
            $table->unsignedBigInteger('imported_row_count')->default(0);
            $table->unsignedBigInteger('rejected_row_count')->default(0);
            $table->string('reconciliation_sha256', 64)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('moneyplugin_legacy_import_rows', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('batch_id');
            $table->string('source_table', 128);
            $table->string('source_primary_key', 191);
            $table->json('source_payload');
            $table->string('payload_sha256', 64);
            $table->string('status', 24)->default('staged');
            $table->string('rejection_reason', 500)->nullable();
            $table->unsignedBigInteger('target_transaction_id')->nullable();
            $table->timestamps();
            $table->unique(['batch_id', 'source_table', 'source_primary_key'], 'mp_legacy_rows_source_uq');
            $table->index(['batch_id', 'status'], 'mp_legacy_rows_batch_status_idx');
            $table->foreign('batch_id', 'mp_legacy_rows_batch_fk')->references('id')->on('moneyplugin_legacy_import_batches')->restrictOnDelete();
            $table->foreign('target_transaction_id', 'mp_legacy_rows_target_tx_fk')->references('id')->on('moneyplugin_ledger_transactions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // This migration is not safe to roll back after financial data is written.
        // Destructive removal must be an explicit, separately reviewed operation.
        throw new LogicException('MoneyPlugin financial storage is irreversible; use a reviewed data-retention procedure.');
    }
};
