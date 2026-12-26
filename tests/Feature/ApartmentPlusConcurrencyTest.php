<?php
namespace Tests\Feature;

use App\Models\Apartment;
use App\Models\SubscriptionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Tests\TestCase;

class ApartmentPlusConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh')->assertExitCode(0);
        $this->beforeApplicationDestroyed(function () { RefreshDatabaseState::$migrated=false;RefreshDatabaseState::$inMemoryConnections=[]; });
    }

    public function test_simultaneous_trial_requests_issue_one_grant_on_isolated_mysql(): void
    {
        if(\Illuminate\Support\Facades\DB::getDriverName()!=='mysql')$this->markTestSkipped('Isolated MySQL row locks required');
        $user=User::factory()->create();$apartment=Apartment::factory()->forUser($user)->create();
        $apartment->members()->attach($user->id,['role'=>'owner','is_active'=>true]);
        app(\App\Support\SubscriptionCheckout::class)->openFree($user,$apartment);
        $barrier=storage_path('framework/testing/plus-race-'.bin2hex(random_bytes(8)));$processes=[];
        try{
            foreach(range(1,2) as $index){$p=new \Symfony\Component\Process\Process([PHP_BINARY,base_path('tests/Support/apartment-plus-worker.php'),(string)$user->id,(string)$apartment->id,$barrier],base_path());$p->setTimeout(45);$p->start();$processes[]=$p;}
            $deadline=microtime(true)+30;
            while(count(glob($barrier.'.ready.*'))<2){if(microtime(true)>$deadline)$this->fail('Workers did not start');usleep(20000);}
            touch($barrier);$results=[];
            foreach($processes as $p){$p->wait();$this->assertSame(0,$p->getExitCode(),$p->getErrorOutput());$results[]=trim($p->getOutput());}
            sort($results);$this->assertSame(['accepted','rejected'],$results);
            $this->assertSame(1,SubscriptionItem::where('plan','trial')->count());
            $this->assertDatabaseCount('user_subscriptions',0);
        }finally{foreach($processes as $p)if($p->isRunning())$p->stop();foreach(glob($barrier.'*') as $file)unlink($file);}
    }
}
