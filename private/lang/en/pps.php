<?php

return [

    'import_title' => 'Import PPS Data',

    'import_description' =>
        'Import port call and fishery product data from an Excel file',

    'select_file' => 'Select Data File',
    'excel_file' => 'Excel File',
    'browse' => 'Browse',
    'no_file_selected' => 'No file selected',

    'allowed_file_types' => 'Only .xlsx files are supported',

    'import_note_title' => 'Import Requirements',

    'import_note_xlsx_only' => 'The file must be in .xlsx Excel format',

    'import_note_excel' =>
        'The file must be in a supported Excel format',

    'import_note_header' =>
        'Column names and order must match the PPS data format',

    'import_note_multiple_species' =>
        'One port call may contain multiple fishery product rows',

    'upload_and_import' => 'Upload and Import',

    'file_required_title' => 'File Required',

    'file_required_message' =>
        'Please select an Excel file before continuing',

    'invalid_file_title' => 'Invalid File Type',

    'invalid_file_message' =>
        'Please select an Excel file with the .xlsx extension',

    'invalid_xlsx_message' =>
        'Please select an Excel file with the .xlsx extension',

    'importing' => 'Importing...',
    'uploading' => 'Uploading...',

    'menu' => 'PPS Data',

    'import_title' => 'Import PPS Data',
    'batch_history' => 'Import History',
    'statistics' => 'PPS Statistics',
    'statistics_title' => 'PPS Statistics',
    'statistics_description' => 'PPS data overview and basic data quality assessment',
    'data_overview' => 'Data Overview',
    'data_quality' => 'Data Quality',
    'basic_statistics' => 'Basic Statistics',
    'total_port_calls' => 'Total Port Calls',
    'total_catch_items' => 'Total Catch Items',
    'unique_vessels' => 'Unique Vessels',
    'total_quantity' => 'Total Catch Quantity',
    'kilograms' => 'kilograms',

    'quality_metric' => 'Metric',
    'data_group' => 'Data Group',
    'count' => 'Count',
    'percentage' => 'Percentage',
    'quality_level' => 'Level',
    'port_call_group' => 'Port Call',
    'catch_item_group' => 'Catch Item',

    'missing_noti_no' => 'Missing NOTI NO',
    'missing_pir_no' => 'Missing PIR NO',
    'missing_noti_and_pir' => 'Missing both NOTI NO and PIR NO',
    'missing_vessel_name' => 'Missing Vessel Name',
    'missing_imo_no' => 'Missing IMO',
    'missing_call_sign' => 'Missing Call Sign',
    'missing_vessel_flag' => 'Missing Vessel Flag',
    'missing_last_port' => 'Missing Last Port',
    'duplicate_noti_no' => 'Duplicate NOTI NO',
    'duplicate_pir_no' => 'Duplicate PIR NO',
    'missing_species_name' => 'Missing Species Name',
    'zero_quantity' => 'Zero Quantity',
    'negative_quantity' => 'Negative Quantity',

    'quality_none' => 'No Issue',
    'quality_low' => 'Low',
    'quality_medium' => 'Medium',
    'quality_high' => 'High',

    'top_flag_states' => 'Top 10 Flag States',
    'top_species' => 'Top 10 Species',
    'rank' => 'Rank',
    'name' => 'Name',
    'no_data' => 'No data available',
    'statistics_load_failed' => 'Unable to load PPS statistics',

    'invalid_csrf' => 'Invalid request. Please try again.',

    'upload_failed' => 'Failed to upload file.',
    'file_too_large' => 'The file size exceeds the allowed limit.',
    'invalid_upload' => 'The uploaded file is invalid.',
    'upload_directory_failed' => 'Unable to create the upload directory.',
    'save_file_failed' => 'Unable to save the uploaded file.',
    'batch_create_failed' => 'Unable to create the import batch.',
    'upload_success' => 'PPS file uploaded successfully.',

    'batch_detail' => 'PPS Batch Details',
    'batch_detail_description' => 'Review PPS import status and processing results',
    'import_batch_information' => 'Import Batch Information',

    'batch_history_description' => 'Review PPS import batches and processing results',
    'import_batches' => 'Import Batches',

    'import_summary' => 'Import Summary',

    'batch_id' => 'Batch ID',
    'original_filename' => 'Original Filename',
    'status' => 'Status',
    'uploaded_by' => 'Uploaded By',
    'created_at' => 'Uploaded At',
    'processing_started_at' => 'Processing Started At',
    'processed_at' => 'Processed At',
    'completed_at' => 'Completed At',
    'file_hash' => 'File Fingerprint',
    'error_message' => 'Error Message',
    'failure_reason' => 'Failure Reason',
    'unknown_user' => 'Unknown User',

    'total_rows' => 'Total Rows',
    'port_call_count' => 'Port Calls',
    'item_count' => 'Item Count',
    'inserted_count' => 'Inserted',
    'updated_count' => 'Updated',
    'skipped_count' => 'Skipped',
    'error_count' => 'Errors',

    'process_file' => 'Process File',
    'retry_process' => 'Retry Processing',
    'processing_file' => 'Processing...',
    'processing_wait' => 'Processing is in progress. Please wait.',
    'processing_completed_message' => 'The PPS import batch has been processed successfully.',
    'processing' => 'Processing...',
    'process_success' => 'PPS batch processed successfully.',
    'process_failed' => 'PPS batch processing failed.',
    'stored_file_not_found' => 'Stored file not found for this batch.',
    'excel_has_no_data' => 'The Excel file has no data to process.',
    'missing_required_columns' => 'Missing required columns',
    'no_valid_records' => 'No valid records found in the uploaded file.',
    'batch_already_processing' => 'This batch is already being processed.',
    'new_import' => 'New Import',

    'error_detail' => 'Error Details',
    'batch_not_found' => 'The specified import batch was not found.',

    'status_pending' => 'Pending',
    'status_processing' => 'Processing',
    'status_completed' => 'Completed',
    'status_failed' => 'Failed',

    'duplicate_file' =>
    'This file has already been uploaded. The existing import batch is shown.',

    'file_hash_failed' =>
        'Unable to calculate the file fingerprint.',

];