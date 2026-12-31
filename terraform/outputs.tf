# NEW PRODUCTION (ARM64)

output "production_instance_id" {
  description = "ID of the new ARM64 production EC2 instance"
  value       = aws_instance.production_arm64.id
}

output "production_public_ip" {
  description = "Static Elastic IPv4 address of the ARM64 production server"
  value       = aws_eip.production.public_ip
}

output "production_public_dns" {
  description = "Public DNS name associated with the production Elastic IP"
  value       = aws_eip.production.public_dns
}

output "production_private_ip" {
  description = "Private IP address of the ARM64 production server"
  value       = aws_instance.production_arm64.private_ip
}

# LEGACY PRODUCTION (X86_64) - ROLLBACK

output "legacy_production_instance_id" {
  description = "ID of the preserved legacy production EC2 instance"
  value       = aws_instance.production.id
}

output "legacy_production_private_ip" {
  description = "Private IP address of the preserved legacy production EC2 instance"
  value       = aws_instance.production.private_ip
}

# NONPRODUCTION (ARM64)

output "nonproduction_instance_id" {
  description = "ID of the optional nonproduction EC2 instance"
  value       = try(aws_instance.nonproduction[0].id, null)
}

output "nonproduction_public_ip" {
  description = "Automatically assigned public IPv4 address of the nonproduction EC2 instance"
  value       = try(aws_instance.nonproduction[0].public_ip, null)
}

output "nonproduction_public_dns" {
  description = "Public DNS name of the nonproduction EC2 instance"
  value       = try(aws_instance.nonproduction[0].public_dns, null)
}

output "nonproduction_private_ip" {
  description = "Private IP address of the nonproduction EC2 instance"
  value       = try(aws_instance.nonproduction[0].private_ip, null)
}

# APPLICATION STORAGE

output "production_s3_bucket_name" {
  description = "S3 bucket used by the production application"
  value       = aws_s3_bucket.project_files.bucket
}

output "nonproduction_s3_bucket_name" {
  description = "S3 bucket used by the nonproduction application"
  value       = aws_s3_bucket.nonproduction_files.bucket
}

# EXISTING PRODUCTION RDS

output "rds_address" {
  description = "Private hostname of the production MySQL database"
  value       = aws_db_instance.production.address
}

output "rds_port" {
  description = "MySQL connection port"
  value       = aws_db_instance.production.port
}

output "rds_database_name" {
  description = "Initial production database name"
  value       = aws_db_instance.production.db_name
}