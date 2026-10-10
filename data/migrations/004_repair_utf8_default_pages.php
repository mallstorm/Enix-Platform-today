<?php
/** Repair only legacy seeded pages containing Unicode replacement characters. */
return (static function ($db): bool {
    \Enix\Content\DefaultPagesRepairService::repair($db, false);
    return true;
})($db);
