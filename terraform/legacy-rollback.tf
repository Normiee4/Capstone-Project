# ============================================================
# LEGACY PRODUCTION INFRASTRUCTURE
# Preserved for rollback during the ARM64 migration.
#
# Do not rename these Terraform resources or remove them
# until the new production deployment is accepted.
# ============================================================

# Legacy production EC2 (x86_64)
resource "aws_instance" "production" {
  ami           = "ami-0e7a84b41899dd92c"
  instance_type = var.instance_type

  # Network configuration
  subnet_id                   = aws_subnet.public.id
  vpc_security_group_ids      = [aws_security_group.production.id]
  associate_public_ip_address = false

  # SSH key pair
  key_name = var.key_name

  # IAM role for existing S3 access
  iam_instance_profile = aws_iam_instance_profile.production.name

  credit_specification {
    cpu_credits = "standard"
  }

  # Require secure instance metadata access
  metadata_options {
    http_endpoint               = "enabled"
    http_tokens                 = "required"
    http_put_response_hop_limit = 2
  }

  # Original root disk
  root_block_device {
    volume_size           = var.root_volume_size
    volume_type           = "gp3"
    encrypted             = true
    delete_on_termination = true
  }

  lifecycle {
    prevent_destroy = true
  }

  tags = {
    Name        = "${var.project_name}-production"
    Project     = var.project_name
    Environment = "production"
  }
}


# Legacy production security group
resource "aws_security_group" "production" {
  name        = "${var.project_name}-production-sg"
  description = "Firewall for the production server"
  vpc_id      = aws_vpc.main.id

  ingress {
    description = "SSH from administrator IP"
    from_port   = 22
    to_port     = 22
    protocol    = "tcp"
    cidr_blocks = [var.admin_ip_cidr]
  }

  egress {
    from_port   = 0
    to_port     = 0
    protocol    = "-1"
    cidr_blocks = ["0.0.0.0/0"]
  }

  tags = {
    Name    = "${var.project_name}-production-sg"
    Project = var.project_name
  }
}

# Legacy production IAM role
resource "aws_iam_role" "production_ec2" {
  name = "${var.project_name}-production-ec2-role"

  assume_role_policy = jsonencode({
    Version = "2012-10-17"

    Statement = [{
      Effect = "Allow"

      Principal = {
        Service = "ec2.amazonaws.com"
      }

      Action = "sts:AssumeRole"
    }]
  })

  tags = {
    Project = var.project_name
  }
}

# Legacy production S3 permissions
resource "aws_iam_role_policy" "production_s3" {
  name = "${var.project_name}-production-s3-access"
  role = aws_iam_role.production_ec2.id

  policy = jsonencode({
    Version = "2012-10-17"

    Statement = [
      {
        Sid      = "GetBucketLocation"
        Effect   = "Allow"
        Action   = "s3:GetBucketLocation"
        Resource = aws_s3_bucket.project_files.arn
      },
      {
        Sid      = "ListApplicationBackups"
        Effect   = "Allow"
        Action   = "s3:ListBucket"
        Resource = aws_s3_bucket.project_files.arn

        Condition = {
          StringLike = {
            "s3:prefix" = [
              "backups/",
              "backups/*"
            ]
          }
        }
      },
      {
        Sid    = "ManageBackups"
        Effect = "Allow"

        Action = [
          "s3:GetObject",
          "s3:PutObject",
          "s3:DeleteObject",
          "s3:AbortMultipartUpload"
        ]

        Resource = "${aws_s3_bucket.project_files.arn}/backups/*"
      },
      {
        Sid    = "UploadImports"
        Effect = "Allow"

        Action = [
          "s3:PutObject",
          "s3:AbortMultipartUpload"
        ]

        Resource = "${aws_s3_bucket.project_files.arn}/imports/*"
      }
    ]
  })
}

# Legacy production instance profile
resource "aws_iam_instance_profile" "production" {
  name = "${var.project_name}-production-instance-profile"
  role = aws_iam_role.production_ec2.name
}

# Legacy production SSM permissions
resource "aws_iam_role_policy_attachment" "production_ssm" {
  role = aws_iam_role.production_ec2.name

  policy_arn = "arn:aws:iam::aws:policy/AmazonSSMManagedInstanceCore"
}
