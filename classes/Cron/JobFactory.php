<?php

namespace HHK\Cron;

/**
 * FakeJob.php
 *
 * @author    Will Ireland <wireland@nonprofitsoftwarecorp.org>
 * @copyright 2010-2022 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */

/**
 * Description of JobFactory
 *
 * @author Will Ireland
 */

class JobFactory {

    /**
     * @param \PDO $dbh
     * @param int $idJob
     * @param bool $dryRun
     * @param string $jobType
     * @return \HHK\Cron\JobInterface
     */
    public static function make(\PDO $dbh, int $idJob, bool $dryRun = false, string $jobType = ""):JobInterface {
        if($idJob > 0){
            $stmt = $dbh->prepare("select * from cronjobs where idJob = :idJob");
            $stmt->execute([":idJob"=>$idJob]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        }else{
            $row = ['Code'=>$jobType, 'Params'=>"{}"];
        }

        if(isset($row['Code'])){
            $class = '\HHK\Cron\\' . $row['Code'];

            // Job types come from gen_lookups, so a code can outlive (or predate) its class.
            if(!class_exists($class) || !is_subclass_of($class, JobInterface::class)){
                return new EmptyJob($dbh, $idJob);
            }

            try{
                $params = json_decode($row['Params'] ?? '{}', true);
                return new $class($dbh, $idJob, $params, $dryRun);
            }catch(\Throwable $e){
                return new EmptyJob($dbh, $idJob);
            }
        }else{
            return new EmptyJob($dbh, $idJob);
        }
    }
}

?>