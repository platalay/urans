# รายงานการติดตั้ง Python สำหรับ URANS บน Windows Server

วันที่ตรวจสอบ: 30 พฤศจิกายน 2026  
ขอบเขต: ตรวจแบบอ่านอย่างเดียวจาก source และ metadata ของเครื่องพัฒนา ไม่ได้เชื่อมต่อ Server หรือฐานข้อมูล ไม่ได้โหลดหรือฝึกโมเดลเดิม และไม่ได้ติดตั้ง library บนเครื่องพัฒนา

## 1. สรุปและข้อจำกัดที่ต้องตัดสินใจก่อน

**ยังไม่ควรเปลี่ยน production ให้ใช้ Python 3.11 หรือชุด library ในรายงานนี้จนกว่าจะตรวจสอบโมเดลที่ใช้งานจริงและทดสอบใน staging ผ่าน** ชุดในข้อ 4 เป็น baseline สำหรับทดสอบและฝึกโมเดลใหม่ ไม่ใช่ชุดที่พิสูจน์แล้วว่าเปิดโมเดลเดิมได้

- เครื่องพัฒนามี `storage\ml\models` ทั้งหมด 38 ไฟล์ `model.joblib` และทุกไฟล์มี `requirements_versions.json` อยู่ใน directory เดียวกัน โดย metadata ทั้ง 38 ชุดระบุ Python **3.13.0**, scikit-learn **1.9.0**, pandas **3.0.5**, NumPy **2.5.1**, joblib **1.5.3** และ Windows 11 x64; 23 ชุดมี Matplotlib **3.11.1** ส่วนอีก 15 ชุดไม่บันทึก Matplotlib และมี `python_versions.json` เพิ่มเติม ไม่ได้พิสูจน์ว่าโมเดลใด active บน Server หรือ Server มีไฟล์ชุดเดียวกัน
- PyPI ระบุ NumPy 2.5.1 ต้องใช้ Python **>=3.12** และไม่มี wheel สำหรับ CPython 3.11 Windows x64 จึงติดตั้ง environment เดิมให้ตรงทั้งหมดบน Python 3.11.9 ไม่ได้ ส่วน SciPy และ transitive dependencies ของ environment ฝึกเดิมไม่ได้บันทึกใน metadata ต้องตรวจจาก environment เดิมหรือ lockfile ที่เชื่อถือได้เพิ่มเติม
- scikit-learn ไม่รองรับการโหลด model ข้ามเวอร์ชัน scikit-learn อย่างเป็นทางการ และ dependencies/Python ต่างเวอร์ชันอาจทำให้โหลดไม่ได้หรือผลเปลี่ยน การโหลดสำเร็จเพียงอย่างเดียวไม่ยืนยันความถูกต้อง จึงต้องเปรียบเทียบผลทำนายและ explain กับค่ามาตรฐานจาก environment เดิมบนข้อมูลทดสอบที่ได้รับอนุญาต
- ทางเลือกเมื่อจำเป็นต้องใช้โมเดลเดิม: สร้าง environment แยกให้ตรงกับ environment ฝึกเดิม รวม Python 3.13.0 และ dependency ทั้งหมดที่ตรวจยืนยันได้ แล้วทดสอบบน staging ของ OS เป้าหมายก่อน; หากทำไม่ได้ ให้พิจารณาฝึกโมเดลใหม่ใน environment 3.11 ที่ผ่านการตรวจสอบและอนุมัติ โดยเก็บโมเดลเดิมไว้ การเปลี่ยนโมเดลหรือการฝึกจริงต้องเป็นงานแยกที่ได้รับอนุญาต การมี Python หลาย environment ไม่ทำให้ source เลือก environment ตามโมเดลได้โดยอัตโนมัติ
- Python 3.11 documentation ระบุ Windows 8.1 ขึ้นไป โดย Server 2016 ยังอยู่ใน extended support ถึง **13 มกราคม 2027**; ไม่ใช่หลักประกันว่า wheel ทุกตัวทำงานบน Server เครื่องนี้ ต้องทดสอบจริง Python 3.11.9 เป็น binary installer รุ่น bugfix สุดท้ายของสาย 3.11 และเก่ากว่า security fixes ปัจจุบัน ควรประเมินช่องโหว่และแผนย้าย OS/Python กับผู้ดูแลก่อน production

## 2. สิ่งที่พบใน source

| รายการ | การใช้งาน |
|---|---|
| `private\python\decision_tree_training.py` | ฝึกและ explain Decision Tree; ใช้ joblib, numpy, pandas, scikit-learn และ matplotlib (`Agg`, ไม่ต้องมี GUI) |
| `private\python\random_forest_training.py` | ฝึกและ explain Random Forest; ใช้ joblib, numpy, pandas และ scikit-learn; scikit-learn ต้องใช้ scipy และ threadpoolctl ด้วย |
| `private\python\generate_vessel_import_template.py` | ใช้ openpyxl สร้าง workbook แบบ static; การรันไฟล์นี้โดยตรงจะ **เขียนทับ** `storage\templates\vessel_import_template.xlsx` จึงห้ามใช้เป็น smoke test |
| `tests\vessel_import_template_formatting.py` | ใช้ openpyxl ตรวจ template และสร้างไฟล์ชั่วคราว; เป็น test ไม่ใช่ web runtime |
| `private\classes\DecisionTreeTrainingService.php` | ทั้ง train และ explain ใช้ `proc_open` เรียกชื่อ literal `python` ผ่าน PATH ไม่ได้ใช้ `PYTHON_PATH` เป็น path ไป interpreter |
| `temp\run_decision_tree_worker.php`, `temp\run_random_forest_worker.php` | PHP CLI worker เชื่อมต่อ DB และเขียนสถานะ/ผลการฝึก; การ train ผ่าน UI ไม่ใช่การทดสอบแบบ read-only |

ไม่พบ `requirements.txt`, `pyproject.toml`, Pipfile หรือ environment lockfile ใน tree ที่ตรวจรวมไฟล์ซ่อน/ignored; จึงไม่มีเวอร์ชันอย่างเป็นทางการสำหรับติดตั้งใหม่ ส่วน `requirements_versions.json` เป็น metadata ราย run ไม่ใช่ lockfile ครบทุก dependency ไม่พบการเรียก generator จาก PHP ใน source ที่ตรวจ ดังนั้น openpyxl จำเป็นเมื่อใช้ generator หรือ test ดังกล่าว ไม่ใช่เงื่อนไขของ ML

## 3. ตรวจ Server และโมเดลก่อนติดตั้ง

ใช้ PowerShell 5.1 แบบ Administrator เฉพาะขั้นตอนที่ต้องใช้สิทธิ์ กำหนดค่าตัวแปรต่อไปนี้ตาม Server จริง; ห้ามสมมติว่า path เครื่องพัฒนาเป็น path production และห้ามเปิดเผย output ที่มีข้อมูลภายใน:

```powershell
$BasePython = 'C:\Program Files\Python311\python.exe'
$UransRoot = 'C:\path\to\urans'             # แก้เป็น project root จริง
$Venv = 'C:\ProgramData\URANS\python311'    # ต้องเป็น path ใหม่ที่ยังไม่มี
$Py = Join-Path $Venv 'Scripts\python.exe'
if (-not (Test-Path -LiteralPath $BasePython -PathType Leaf)) { throw 'Python ไม่พบ' }
if (-not (Test-Path -LiteralPath $UransRoot -PathType Container)) { throw 'URANS root ไม่พบ' }
& $BasePython -B -c "import sys,struct; print(sys.version); print('bits=',struct.calcsize('P')*8); print('exe=',sys.executable)"
if ($LASTEXITCODE -ne 0) { throw 'ตรวจ Python ไม่สำเร็จ' }
& $BasePython -m pip --version
if ($LASTEXITCODE -ne 0) { throw 'pip ไม่พร้อม' }
Get-CimInstance Win32_OperatingSystem | Select-Object Caption, Version, OSArchitecture
Get-ItemProperty 'HKLM:\SOFTWARE\Microsoft\VisualStudio\14.0\VC\Runtimes\x64' -ErrorAction SilentlyContinue |
    Select-Object Installed, Version
```

ตรวจให้ได้ Python 3.11.9 64-bit, pip และ Windows x64 จริง; หาก VC++ runtime หายหรือ import native library มี DLL error ให้ผู้ดูแลตรวจและติดตั้ง [Microsoft Visual C++ Redistributable x64](https://learn.microsoft.com/en-us/cpp/windows/latest-supported-vc-redist?view=msvc-170) ตามนโยบายองค์กร Microsoft ระบุ Server 2016 อยู่ในรายการที่รองรับ การติดตั้ง runtime อาจกระทบเครื่องและอาจต้อง restart จึงไม่ติดตั้งอัตโนมัติ

ตรวจ metadata ของ **ทุก model file บน Server** โดยไม่โหลด pickle:

```powershell
$ModelsDir = Join-Path $UransRoot 'storage\ml\models'
if (-not (Test-Path -LiteralPath $ModelsDir -PathType Container)) { throw 'ไม่พบ directory โมเดล ตรวจ path ก่อน' }
$models = @(Get-ChildItem -LiteralPath $ModelsDir -Filter 'model.joblib' -File -Recurse)
if ($models.Count -eq 0) { Write-Warning 'ไม่พบ model.joblib ใน directory นี้; ตรวจตำแหน่งและ active model เพิ่มเติม' }
foreach ($model in $models) {
    $versionFile = Join-Path $model.DirectoryName 'requirements_versions.json'
    if (-not (Test-Path -LiteralPath $versionFile -PathType Leaf)) {
        Write-Warning "ไม่มี metadata: $($model.FullName)"
        continue
    }
    try { $v = Get-Content -LiteralPath $versionFile -Raw -Encoding UTF8 | ConvertFrom-Json }
    catch { Write-Warning "อ่าน metadata ไม่ได้: $versionFile"; continue }
    [pscustomobject]@{
        Run = $model.Directory.Name; Python = $v.python; Sklearn = $v.scikit_learn
        Numpy = $v.numpy; Pandas = $v.pandas; Joblib = $v.joblib; Matplotlib = $v.matplotlib
    }
}
```

ให้ผู้ดูแลระบุ active model จาก registry/ขั้นตอนปฏิบัติงานจริงแบบ read-only แล้วตรวจ metadata ของ run นั้น รวมถึงตรวจ version SciPy, threadpoolctl และแพ็กเกจอื่นจาก environment ฝึกเดิม หากไม่มีหลักฐานถือว่า **ยังยืนยันความเข้ากันไม่ได้** อย่าส่งไฟล์โมเดลหรือข้อมูลจริงไปยังบริการภายนอก

## 4. สร้าง environment แยกสำหรับ Python 3.11

ทำเฉพาะหลังอนุมัติแนวทาง baseline/staging แล้ว; คำสั่งต่อไปติดตั้งลง venv ใหม่เท่านั้น ไม่แก้ Python เดิมหรือโมเดลเดิม ต้องมีสิทธิเขียนตำแหน่ง venv และเข้าถึง PyPI หรือ mirror ภายในที่อนุมัติ ไม่ใช้ `--user` และไม่ต้อง activate venv

| แพ็กเกจที่ pin | หน้าที่ |
|---|---|
| `numpy==1.26.4`, `pandas==2.2.3` | array และ CSV/dataframe |
| `scipy==1.13.1`, `scikit-learn==1.5.2` | scientific backend, Decision Tree และ Random Forest |
| `joblib==1.4.2`, `threadpoolctl==3.5.0` | serialization และควบคุม thread pool |
| `matplotlib==3.9.2` | สร้างภาพ Decision Tree |
| `openpyxl==3.1.5` | generator/test ของ workbook; สามารถละได้หากไม่ใช้ทั้งสอง |

PyPI metadata แสดงว่าแพ็กเกจข้างต้นรองรับ Python 3.11 และมี wheel Windows x64 หรือ universal wheel; นี่เป็นการตรวจ metadata ไม่ใช่ผลทดสอบบน Server. pandas ต้องใช้ `python-dateutil`, `pytz`, `tzdata`; matplotlib ต้องใช้ `contourpy`, `cycler`, `fonttools`, `kiwisolver`, `packaging`, `pillow`, `pyparsing`, `python-dateutil`; openpyxl ต้องใช้ `et-xmlfile`; `python-dateutil` ใช้ `six`. pip จะ resolve dependency เหล่านี้ตาม metadata สำหรับ Python 3.11 โดยยัง **ไม่ได้ pin** ทุกตัว จึงต้องบันทึกและตรวจชุดที่ resolve ได้ ไม่ถือว่าเป็น lockfile ที่ reproducible หรือผ่าน security review

```powershell
if (Test-Path -LiteralPath $Venv) { throw "มี path นี้อยู่แล้ว ห้ามเขียนทับ: $Venv" }
& $BasePython -m venv $Venv
if ($LASTEXITCODE -ne 0) { throw 'สร้าง venv ไม่สำเร็จ' }
& $Py -m pip --version
if ($LASTEXITCODE -ne 0) { throw 'pip ใน venv ไม่พร้อม' }
& $Py -m pip install --only-binary=:all: `
    'numpy==1.26.4' 'scipy==1.13.1' 'pandas==2.2.3' `
    'scikit-learn==1.5.2' 'joblib==1.4.2' 'threadpoolctl==3.5.0' `
    'matplotlib==3.9.2' 'openpyxl==3.1.5'
if ($LASTEXITCODE -ne 0) { throw 'ติดตั้งไม่สำเร็จ หยุดและตรวจ error; ห้าม fallback ไป build จาก source โดยไม่อนุมัติ' }
& $Py -m pip check
if ($LASTEXITCODE -ne 0) { throw 'dependency conflict' }
& $Py -m pip freeze
if ($LASTEXITCODE -ne 0) { throw 'อ่านรายการแพ็กเกจไม่สำเร็จ' }
```

บันทึก output ของ `pip freeze` ไว้นอก web root ตามกระบวนการ change control หลังตรวจและทดสอบแล้วควรจัดทำ lock ครบทุก dependency พร้อม hashes และ wheelhouse ที่ตรวจสอบแหล่งที่มาเพื่อ deploy ซ้ำ; อย่าอัปเกรด pip/setuptools หรือแพ็กเกจโดยไม่ทดสอบใหม่ การติดตั้งและ cache ของ pip ย่อมเขียนไฟล์บน Server; คำสั่งไม่แก้ฐานข้อมูลหรือโมเดล

## 5. ตั้งค่า IIS/PHP หลัง staging ผ่านและได้รับอนุมัติ

1. ตรวจ site, application pool, identity และ FastCGI mapping จริงด้วย IIS Manager; PHP สำหรับ IIS เป็น `php-cgi.exe` แต่ worker ต้องใช้ **`php.exe` CLI** ตรวจว่ามี `temp\run_decision_tree_worker.php` และ `temp\run_random_forest_worker.php` บน Server
2. ใน application pool environment ของ IIS 10 ตั้ง `PATH` โดย **นำ `<venv>\Scripts` ขึ้นต้นและตามด้วย PATH เดิมทั้งหมด** ไม่ใช่แทนที่ด้วย path เดียว เช่น `C:\ProgramData\URANS\python311\Scripts;<ค่า PATH เดิม>` ตรวจ PATH ของ FastCGI ที่อาจ override และ `.env` ที่ `private\config\config.php` โหลดด้วย ไม่ตั้ง `PYTHONHOME` หรือ `PYTHONPATH` ข้าม environment; ไม่ใช้ `PYTHON_PATH` เพื่อชี้ executable เพราะเป็นเพียง directory constant
3. ตรวจและกำหนด `URANS_PHP_CLI_PATH` เฉพาะเมื่อ `php.exe` ไม่อยู่ใน `PHP_BINDIR`; ตัวแปรนี้ต้องชี้ `php.exe` จริง ไม่ใช่ `php-cgi.exe` และ `.env` อาจ override environment จาก IIS คำสั่งตัวอย่างสำหรับตรวจ CLI ด้านล่างไม่ได้ตั้งค่า IIS หรือแก้ `.env`
4. identity ที่รัน PHP/FastCGI และ worker ต้องอ่าน/execute venv, base Python และ source รวมถึงอ่าน dataset/model ที่ได้รับอนุญาต; สำหรับการทำงานจริงต้องมีสิทธิเขียนเฉพาะพื้นที่ `storage\ml\models`, `storage\ml\logs`, `storage\ml\tmp` และพื้นที่ที่ workflow ต้องใช้ตาม ACL ของระบบ ไม่ให้ web user เขียน venv/source/โมเดลโดยไม่จำเป็น ตรวจ ACL ตาม identity จริงด้วย `icacls` ก่อนขอผู้ดูแลปรับ ห้ามให้ `Everyone` full control
5. ตรวจ `disable_functions` ของ **PHP ที่ IIS ใช้** ให้ `proc_open`, `popen` และ `pclose` ใช้งานได้ รวมทั้ง policy ที่อนุญาต `cmd.exe`, child process และ `start /B` การตั้งค่า CLI อาจไม่เหมือน FastCGI; ห้ามปิดการป้องกันแบบกว้างโดยไม่ประเมิน
6. Matplotlib ต้องมี temp/cache ที่ identity เขียนได้; หาก profile ไม่มีสิทธิ์ ให้ผู้ดูแลกำหนด `MPLCONFIGDIR` เป็น directory แยกนอก web root ที่ identity เขียนได้และ ACL จำกัดเท่านั้น พร้อมตรวจ `TEMP`/`TMP`. `Agg` ถูกตั้งใน script แล้ว ไม่จำเป็นต้องตั้ง `MPLBACKEND`
7. สำรองค่า config เดิมและทำตาม change window; recycle **เฉพาะ application pool** หลังเปลี่ยน environment เพื่อให้ process ใหม่รับค่า ตรวจ FastCGI process ที่ยังค้างและ PATH จริงด้วย หากใช้ FastCGI setting ร่วมหลาย site ให้ประเมินผลกระทบก่อน อย่าเปลี่ยน machine PATH หรือ recycle ทุก pool โดยไม่จำเป็น

`URANS_PHP_CLI_PATH` เป็น PHP CLI ไม่ใช่ Python; source ไม่มีตัวแปรเลือก Python executable โดยตรง และการเพิ่ม venv ไว้ใน PATH ของ PowerShell ผู้ดูแลเพียงอย่างเดียว **ไม่ตั้งค่า IIS**. การเปลี่ยน PATH ของ pool มีผลต่อทั้ง train และ explain รวมถึง worker ที่สืบทอด environment จึงอาจทำให้โมเดลเก่าใช้ไม่ได้

## 6. ทดสอบโดยไม่แตะข้อมูลและโมเดลเดิม

รันใน PowerShell เดิมหลังข้อ 3–4 ตั้งตัวแปรไว้แล้ว คำสั่งทดสอบต่อไปใช้ venv โดยตรงและสร้างเฉพาะไฟล์สังเคราะห์ใน temporary directory ที่ Python ลบเมื่อเสร็จ ไม่เรียก DB, ไม่เรียก generator แบบ main, ไม่ใช้ API/UI train หรือ explain จริง ไม่ตรวจความเข้ากันของโมเดลเดิม

### 6.1 Import และ CLI

```powershell
& $Py -B -c "import sys, numpy, scipy, pandas, sklearn, joblib, threadpoolctl, matplotlib, openpyxl; print(sys.executable); print('numpy', numpy.__version__, 'scipy', scipy.__version__, 'pandas', pandas.__version__, 'sklearn', sklearn.__version__, 'joblib', joblib.__version__, 'threadpoolctl', threadpoolctl.__version__, 'matplotlib', matplotlib.__version__, 'openpyxl', openpyxl.__version__)"
if ($LASTEXITCODE -ne 0) { throw 'import ไม่สำเร็จ' }
& $Py -B (Join-Path $UransRoot 'private\python\decision_tree_training.py') --help
if ($LASTEXITCODE -ne 0) { throw 'Decision Tree CLI ไม่พร้อม' }
& $Py -B (Join-Path $UransRoot 'private\python\random_forest_training.py') --help
if ($LASTEXITCODE -ne 0) { throw 'Random Forest CLI ไม่พร้อม' }
```

Matplotlib อาจสร้าง cache ใน user profile หรือ temp เมื่อ import; ตรวจสิทธิก่อน ทั้งนี้ `--help` ยืนยัน import/argument parser เท่านั้น

### 6.2 ฝึกและ explain ด้วยข้อมูลสังเคราะห์นอก URANS

บล็อกนี้เรียก **script จริง** ทั้งสอง ฝึกโมเดลสังเคราะห์และตรวจผล explain/รูปภาพใน temporary directory ใหม่เท่านั้น ต้องมีพื้นที่ว่างและสิทธิเขียน TEMP:

```powershell
$env:URANS_SMOKE_ROOT = $UransRoot
@'
import csv, json, os, subprocess, sys, tempfile
from pathlib import Path

root = Path(os.environ["URANS_SMOKE_ROOT"])
scripts = root / "private" / "python"
with tempfile.TemporaryDirectory(prefix="urans-python-smoke-") as tmp:
    base = Path(tmp)
    os.environ["MPLCONFIGDIR"] = str(base / "mpl")
    os.environ["PYTHONDONTWRITEBYTECODE"] = "1"
    csv_path = base / "synthetic.csv"
    with csv_path.open("w", encoding="utf-8", newline="") as f:
        writer = csv.writer(f)
        writer.writerow(["amount", "category", "RISK_LEVEL"])
        for i in range(90):
            writer.writerow([i % 30, ["A", "B", "C"][i % 3],
                             ["LOW", "MEDIUM", "HIGH"][i % 3]])
    manifest = base / "dataset_manifest.json"
    manifest.write_text(json.dumps({"status": "READY", "rows_built": 90,
        "can_train_model": True, "trained_classes": ["LOW", "MEDIUM", "HIGH"]}),
        encoding="utf-8")
    for name in ("decision_tree_training.py", "random_forest_training.py"):
        run = base / name.replace(".py", "")
        run.mkdir()
        train_in, result, progress = run / "input.json", run / "result.json", run / "progress.json"
        train_in.write_text(json.dumps({"model_run_id": "SYNTHETIC", "dataset_run_id": "SYNTHETIC",
            "dataset_csv_path": str(csv_path), "dataset_manifest_path": str(manifest),
            "artifact_dir": str(run), "parameters": {"n_estimators": 10}}), encoding="utf-8")
        subprocess.run([sys.executable, "-B", str(scripts / name), "--mode", "train",
                        "--input", str(train_in), "--result", str(result),
                        "--progress", str(progress)], check=True)
        outcome = json.loads(result.read_text(encoding="utf-8"))
        if outcome.get("status") not in ("READY", "READY_WITH_WARNING"):
            raise RuntimeError(f"{name} training failed: {outcome}")
        model, metadata = run / "model.joblib", run / "model_metadata.json"
        if not model.is_file() or not metadata.is_file():
            raise RuntimeError(f"{name}: missing model or metadata")
        if name.startswith("decision") and not (run / "decision_tree.png").is_file():
            raise RuntimeError("Decision Tree image missing")
        explain_in, explain_out = run / "explain_in.json", run / "explain_out.json"
        explain_in.write_text(json.dumps({"model_run_id": "SYNTHETIC", "model_path": str(model),
            "metadata_path": str(metadata), "row": {"amount": 4, "category": "B"}}),
            encoding="utf-8")
        subprocess.run([sys.executable, "-B", str(scripts / name), "--mode", "explain",
                        "--input", str(explain_in), "--result", str(explain_out)], check=True)
        explanation = json.loads(explain_out.read_text(encoding="utf-8"))
        if explanation.get("success") is not True or explanation.get("predicted_label") not in ("LOW", "MEDIUM", "HIGH"):
            raise RuntimeError(f"{name} explain failed: {explanation}")
        print(f"PASS {name}: {outcome['status']}, explain={explanation['predicted_label']}")
'@ | & $Py -B -
if ($LASTEXITCODE -ne 0) { throw 'synthetic smoke test ไม่ผ่าน' }
Remove-Item Env:\URANS_SMOKE_ROOT
```

ต้องเห็น PASS สองบรรทัด; training script อาจคืน exit code 0 แม้ `status` เป็น FAILED จึงต้องตรวจ JSON ตามตัวอย่างด้วย. test นี้ไม่วัดคุณภาพโมเดลหรือพิสูจน์ผล production

### 6.3 ตรวจ PHP CLI เรียก `python` ผ่าน PATH

กำหนด `$PhpCli` เป็น path จริงของ PHP CLI แล้วรัน ตัวอย่างตั้ง PATH **เฉพาะ PowerShell process นี้**:

```powershell
$PhpCli = 'C:\path\to\php\php.exe'  # แก้ path จริง
if (-not (Test-Path -LiteralPath $PhpCli -PathType Leaf)) { throw 'ไม่พบ php.exe' }
$oldPath = $env:PATH
try {
    $env:PATH = (Join-Path $Venv 'Scripts') + ';' + $oldPath
    @'
<?php
$cmd = escapeshellarg('python') . ' -c ' . escapeshellarg('import sys; print(sys.executable); print(sys.version)');
$p = proc_open($cmd, [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
if (!is_resource($p)) { file_put_contents('php://stderr', "proc_open failed\n"); exit(1); }
fclose($pipes[0]);
echo stream_get_contents($pipes[1]); fclose($pipes[1]);
$error = stream_get_contents($pipes[2]); fclose($pipes[2]);
if ($error !== '') { file_put_contents('php://stderr', $error); }
exit(proc_close($p));
'@ | & $PhpCli
    if ($LASTEXITCODE -ne 0) { throw 'PHP เรียก Python ไม่สำเร็จ' }
} finally { $env:PATH = $oldPath }
```

ผลต้องชี้ `...\python311\Scripts\python.exe` และ Python 3.11.9. นี่เป็นเพียง CLI probe ไม่พิสูจน์ IIS/FastCGI หรือ background worker: ให้ผู้ดูแลตรวจ `PATH`, `sys.executable`, PHP `disable_functions` และสิทธิ์จาก **process IIS/worker identity จริง** ด้วย diagnostic ภายในที่จำกัดสิทธิ์และได้รับอนุมัติ แล้วนำ diagnostic ออกหลังใช้ ห้ามเปิด diagnostic สาธารณะ; ไม่มี endpoint ใน source ที่ตรวจซึ่งยืนยันการเรียก Python ผ่าน IIS แบบไม่เขียนข้อมูลได้โดยตรง

หากต้องการรับรองโมเดลเดิม ให้ทดสอบใน staging แยกโดยใช้สำเนาโมเดลที่เชื่อถือได้เท่านั้น (`joblib.load` สามารถ execute code ได้) พร้อมชุดตัวอย่างที่ได้รับอนุญาต เปรียบเทียบ label, probability, explain และ tolerance กับผลจาก environment ฝึกเดิม ตรวจ checksum ก่อน/หลัง; ห้ามใช้ output ของ test นี้ไปแทนโมเดลจริงโดยอัตโนมัติ

## 7. แหล่งอ้างอิง

- Source ปัจจุบัน: [DecisionTreeTrainingService.php](private/classes/DecisionTreeTrainingService.php), [Decision Tree](private/python/decision_tree_training.py), [Random Forest](private/python/random_forest_training.py), [generator](private/python/generate_vessel_import_template.py), [config loader](private/config/config.php), [.env.example](.env.example)
- [Python 3.11 บน Windows](https://docs.python.org/3.11/using/windows.html), [Python 3.11.9 release](https://www.python.org/downloads/release/python-3119/), [Windows Server 2016 lifecycle](https://learn.microsoft.com/en-us/lifecycle/products/windows-server-2016)
- [scikit-learn model persistence และความเสี่ยง pickle](https://scikit-learn.org/1.8/model_persistence.html), [scikit-learn 1.5 dependencies](https://scikit-learn.org/1.5/install.html), [NumPy 2.5.1 PyPI metadata](https://pypi.org/pypi/numpy/2.5.1/json), [venv](https://docs.python.org/3.11/library/venv.html)
- [IIS application pool environment](https://learn.microsoft.com/en-us/iis/configuration/system.applicationhost/applicationpools/add/environmentvariables/), [FastCGI environment](https://learn.microsoft.com/en-us/iis/configuration/system.webserver/fastcgi/application/environmentvariables/environmentvariable), [PHP on IIS](https://www.php.net/manual/en/install.windows.iis.php), [Matplotlib environment](https://matplotlib.org/stable/install/environment_variables_faq.html)
