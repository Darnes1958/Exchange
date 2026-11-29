<?php

namespace App\Console\Commands;

use App\Support\CompanyDatabaseReset;
use Illuminate\Console\Command;
use Throwable;

class ResetCompanyDatabase extends Command
{
    protected $signature = 'exchange:reset
        {connection : اسم اتصال قاعدة الشركة، مثل testEXC}
        {--force : التنفيذ دون طلب التأكيد}';

    protected $description = 'يمسح قاعدة شركة أو ينشئها، ثم يترك فيها القيم الافتراضية فقط';

    public function handle(CompanyDatabaseReset $reset): int
    {
        try {
            $connection = $reset->resolve((string) $this->argument('connection'));
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $database = (string) config("database.connections.{$connection}.database");
        $this->warn("سيُمسح كل محتوى قاعدة الشركة «{$connection}» ({$database}) ويُستبدل بالقيم الافتراضية فقط.");
        $this->line('حسابات المستخدمين وكلمات المرور تبقى في القاعدة المركزية، ويُحدَّث فرع المدير والصراف فقط.');

        if (! $this->option('force') && ! $this->confirm('هل تريد المتابعة؟')) {
            $this->info('تم الإلغاء.');

            return self::SUCCESS;
        }

        try {
            $summary = $reset->reset($connection);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('أصبحت القاعدة على القيم الافتراضية.');
        $this->line('الفرع: الفرع الرئيسي');
        $this->line('الخزينة: الخزينة الرئيسية');
        $this->line('الزبون: عام');
        $this->line('زبون الفيزا: بسام (عام)');
        $this->line('العملات: '.$summary['currencies']);
        $this->line('الدول: '.$summary['countries']);
        $this->line('الحسابات الخارجية: '.$summary['external_accounts']);
        $this->line('المكاتب الخارجية: '.$summary['external_offices']);
        $this->line('خزائن الصرافين: '.($summary['cashiers'] === [] ? 'لا يوجد صراف تابع لهذه القاعدة' : implode('، ', $summary['cashiers'])));

        return self::SUCCESS;
    }
}
