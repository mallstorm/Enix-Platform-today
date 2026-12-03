<?php
final class AccMemoryDb implements \Enix\Database\DatabaseInterface
{
    public array $tables=[]; private array $seq=[];
    public function connect(): bool{return true;} public function close(): void{} public function query(string $sql,array $params=[]): mixed{return true;}
    public function findOne(string $table,array $conditions=[]): ?array { $all=$this->findAll($table,$conditions,['limit'=>1]); return $all[0]??null; }
    public function findAll(string $table,array $conditions=[],array $options=[]): array {
        $rows=array_values(array_filter($this->tables[$table]??[],function($row)use($conditions){foreach($conditions as $k=>$v){if(is_array($v)){if(!in_array($row[$k]??null,$v,true))return false;}elseif(($row[$k]??null)!=$v)return false;}return true;}));
        if(!empty($options['order'])){
            $spec=array_map('trim',explode(',',(string)$options['order']));
            usort($rows,function($a,$b)use($spec){foreach($spec as $part){$bits=preg_split('/\s+/',trim($part));$k=$bits[0]??'id';$desc=strtoupper($bits[1]??'ASC')==='DESC';$cmp=($a[$k]??null)<=>($b[$k]??null);if($cmp!==0)return $desc?-$cmp:$cmp;}return 0;});
        }
        $offset=(int)($options['offset']??0); if(!empty($options['limit']))$rows=array_slice($rows,$offset,(int)$options['limit']);
        return $rows;
    }
    public function insert(string $table,array $data): int { $id=(int)($data['id']??(($this->seq[$table]??0)+1));$this->seq[$table]=max($this->seq[$table]??0,$id);$data['id']=$id;$this->tables[$table][]=$data;return $id; }
    public function update(string $table,array $data,array $conditions): int {$n=0;if(!isset($this->tables[$table]))return 0;foreach($this->tables[$table] as $i=>$row){$match=true;foreach($conditions as $k=>$v){if(($row[$k]??null)!=$v){$match=false;break;}}if($match){$this->tables[$table][$i]=array_replace($row,$data);$n++;}}return $n;}
    public function delete(string $table,array $conditions): int{$before=count($this->tables[$table]??[]);$this->tables[$table]=array_values(array_filter($this->tables[$table]??[],function($row)use($conditions){foreach($conditions as $k=>$v)if(($row[$k]??null)!=$v)return true;return false;}));return $before-count($this->tables[$table]);}
    public function count(string $table,array $conditions=[]): int{return count($this->findAll($table,$conditions));} public function beginTransaction(): bool{return true;} public function commit(): bool{return true;} public function rollback(): bool{return true;}
    public function escape($value): string{return (string)$value;} public function lastInsertId(): int{return 0;} public function getType(): string{return 'memory';}
}

